<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace gradingform_benchmarks\tga;

/**
 * Assignment Benchmarks - fetch a unit of competency from training.gov.au.
 *
 * Sources, in order:
 * 1. The published component XML file (https://training.gov.au/TrainingComponentFiles/{Package}/{Code}_R{n}.xml),
 *    used when it contains the unit text as HTML paragraphs / list items.
 * 2. The TGA SOAP web service (TrainingComponentServiceV13), when TGA web-service credentials are set on
 *    the plugin's settings page. Authentication uses a WS-Security UsernameToken header.
 * The REST endpoint is used for the unit title when available.
 *
 * Successful results are cached for 30 days (application cache 'tgaunits').
 *
 * Result shape (keys kept from earlier versions; 'criteria' and 'assessmentConditions' added):
 *   code, title, releaseDate, description,
 *   elements => [['code' => '1', 'name' => '...', 'performanceCriteria' => ['text', ...],
 *                 'criteria' => [['code' => '1.1', 'text' => '...'], ...]], ...],
 *   performanceEvidence => [string], knowledgeEvidence => [string], assessmentConditions => [string].
 *
 * @package    gradingform_benchmarks
 * @copyright  2025 AI Grader <support@lmshostingservices.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class training_component {
    /** @var string TGA SOAP service WSDL. */
    private const WSDL = 'https://ws.training.gov.au/Deewr.Tga.Webservices/TrainingComponentServiceV13.svc?wsdl';
    /** @var string Base URL of published component files. */
    private const XML_BASE = 'https://training.gov.au/TrainingComponentFiles/';
    /** @var string Base URL of the REST metadata endpoint. */
    private const REST_BASE = 'https://training.gov.au/api/Training/';
    /** @var string WS-Security namespace. */
    private const WSSE_NS = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';
    /** @var string WS-Security plain-text password type. */
    private const WSSE_PASSWORDTEXT =
        'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText';

    /** @var \SoapClient|null */
    private $client = null;
    /** @var string */
    private $username;
    /** @var string */
    private $password;
    /** @var string Last failure reason, for diagnostics. */
    private $lasterror = '';

    /**
     * Constructor: credentials come from the plugin settings page, or $CFG->TGA_USERNAME / TGA_PASSWORD.
     */
    public function __construct() {
        global $CFG;
        $this->username = (string) get_config('gradingform_benchmarks', 'tga_username');
        $this->password = (string) get_config('gradingform_benchmarks', 'tga_password');
        if ($this->username === '' && !empty($CFG->TGA_USERNAME)) {
            $this->username = $CFG->TGA_USERNAME;
        }
        if ($this->password === '' && !empty($CFG->TGA_PASSWORD)) {
            $this->password = $CFG->TGA_PASSWORD;
        }
    }

    /**
     * Whether TGA web-service credentials are configured.
     *
     * @return bool
     */
    public function has_credentials(): bool {
        return $this->username !== '' && $this->password !== '';
    }

    /**
     * Why the last get_unit() call returned null ('' when it succeeded).
     *
     * @return string
     */
    public function get_last_error(): string {
        return $this->lasterror;
    }

    /**
     * Fetch a unit of competency.
     *
     * @param string $code Unit code, e.g. BSBWHS211.
     * @return array|null Unit data (see class comment), or null when it cannot be found.
     */
    public function get_unit(string $code): ?array {
        $this->lasterror = '';
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9]{4,20}$/', $code)) {
            $this->lasterror = 'invalidcode';
            return null;
        }

        $cache = \cache::make('gradingform_benchmarks', 'tgaunits');
        $cached = $cache->get($code);
        if (is_array($cached)) {
            return $cached;
        }

        $unit = null;
        try {
            $xmldata = $this->fetch_xml_content($code);
            if ($xmldata && !empty($xmldata['elements'])) {
                $metadata = $this->fetch_rest_metadata($code);
                $unit = [
                    'code' => $code,
                    'title' => $metadata['title'] ?? '',
                    'releaseDate' => $metadata['releaseDate'] ?? '',
                    'description' => $xmldata['application'] ?? '',
                    'elements' => $xmldata['elements'],
                    'performanceEvidence' => $xmldata['performanceEvidence'] ?? [],
                    'knowledgeEvidence' => $xmldata['knowledgeEvidence'] ?? [],
                    'assessmentConditions' => $xmldata['assessmentConditions'] ?? [],
                ];
            } else {
                $unit = $this->call_soap_api($code);
            }
        } catch (\Throwable $e) {
            $this->lasterror = 'error';
            debugging('TGA fetch error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $unit = null;
        }

        if ($unit && !empty($unit['elements'])) {
            $unit['title'] = $unit['title'] !== '' ? $unit['title'] : $code;
            $cache->set($code, $unit);
            return $unit;
        }
        if ($this->lasterror === '') {
            $this->lasterror = $this->has_credentials() ? 'notfound' : 'nocredentials';
        }
        return null;
    }

    /**
     * Clear all cached units (e.g. after credentials change).
     */
    public static function purge_cache(): void {
        \cache::make('gradingform_benchmarks', 'tgaunits')->purge();
    }

    /**
     * Download and parse the published component XML file.
     *
     * @param string $code
     * @param int $release
     * @return array|null
     */
    private function fetch_xml_content(string $code, int $release = 1): ?array {
        $url = self::XML_BASE . $this->extract_package_code($code) . '/' . $code . '_R' . $release . '.xml';
        $xml = $this->http_get($url, 15);
        return $xml ? $this->parse_xml_content($xml) : null;
    }

    /**
     * Parse unit text out of an XML/HTML document.
     *
     * @param string $xml
     * @return array
     */
    public function parse_xml_content(string $xml): array {
        $elements = [];
        $performanceevidence = [];
        $knowledgeevidence = [];
        $assessmentconditions = [];
        $application = '';

        $currentelement = null;
        $section = '';

        foreach ($this->extract_all_text_content($xml) as $text) {
            $lower = \core_text::strtolower($text);
            $short = \core_text::strlen($text) < 50;

            if (strpos($lower, 'elements and performance criteria') !== false) {
                $section = 'elements';
                continue;
            }
            if ($short && strpos($lower, 'performance evidence') !== false) {
                $section = 'pe';
                continue;
            }
            if ($short && strpos($lower, 'knowledge evidence') !== false) {
                $section = 'ke';
                continue;
            }
            if ($short && strpos($lower, 'assessment conditions') !== false) {
                $section = 'ac';
                continue;
            }
            if ($lower === 'application') {
                $section = 'application';
                continue;
            }

            switch ($section) {
                case 'elements':
                    if (preg_match('/^(\d+)\.\s+(.+)$/u', $text, $m)) {
                        if ($currentelement) {
                            $elements[] = $currentelement;
                        }
                        $currentelement = ['code' => $m[1], 'name' => $m[2], 'performanceCriteria' => [], 'criteria' => []];
                    } else if ($currentelement && preg_match('/^(\d+)\.(\d+)\.?\s+(.+)$/u', $text, $m)) {
                        $currentelement['performanceCriteria'][] = $m[3];
                        $currentelement['criteria'][] = ['code' => $m[1] . '.' . $m[2], 'text' => $m[3]];
                    }
                    break;
                case 'pe':
                    $performanceevidence = array_merge($performanceevidence, $this->flatten_evidence_text($text));
                    break;
                case 'ke':
                    $knowledgeevidence = array_merge($knowledgeevidence, $this->flatten_evidence_text($text));
                    break;
                case 'ac':
                    $assessmentconditions = array_merge($assessmentconditions, $this->flatten_evidence_text($text));
                    break;
                case 'application':
                    if (\core_text::strlen($text) > 20) {
                        $application .= ($application ? ' ' : '') . $text;
                    }
                    break;
            }
        }
        if ($currentelement) {
            $elements[] = $currentelement;
        }

        return [
            'elements' => $elements,
            'performanceEvidence' => $this->clean_evidence_array($performanceevidence),
            'knowledgeEvidence' => $this->clean_evidence_array($knowledgeevidence),
            'assessmentConditions' => $this->clean_evidence_array($assessmentconditions),
            'application' => $application,
        ];
    }

    /**
     * Extract the text of list items and paragraphs, in document order.
     *
     * @param string $html
     * @return string[]
     */
    private function extract_all_text_content(string $html): array {
        $out = [];
        preg_match_all('/<(li|p)\b[^>]*>(.*?)<\/\1>/si', $html, $matches);
        foreach ($matches[2] as $fragment) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($fragment), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if (\core_text::strlen($text) > 2) {
                $out[] = $text;
            }
        }
        return $out;
    }

    /**
     * Flatten one evidence paragraph into criteria.
     *
     * @param string $text
     * @return string[]
     */
    private function flatten_evidence_text(string $text): array {
        $text = preg_replace('/^[\-•\*○●]\s*/u', '', trim($text));
        if (preg_match('/^(the candidate must|during the above|there must be)/i', $text)) {
            return [];
        }
        $text = preg_replace('/,?\s*including:?\s*$/i', '', $text);
        if (preg_match('/:$/', trim($text))) {
            return [];
        }
        $items = [];
        foreach (preg_split('/\s*;\s*/', $text) as $part) {
            $part = trim($part);
            if (\core_text::strlen($part) > 3) {
                $items[] = $this->simplify_criterion($part);
            }
        }
        return $items;
    }

    /**
     * Tidy one criterion.
     *
     * @param string $text
     * @return string
     */
    private function simplify_criterion(string $text): string {
        $text = rtrim(preg_replace('/^[\-•\*○●]\s*/u', '', trim($text)), '.');
        if ($text !== '') {
            $text = \core_text::strtoupper(\core_text::substr($text, 0, 1)) . \core_text::substr($text, 1);
        }
        if (\core_text::strlen($text) > 200) {
            $sentences = preg_split('/(?<=[.!?])\s+/', $text, 2);
            if (count($sentences) > 1 && \core_text::strlen($sentences[0]) > 20) {
                $text = rtrim($sentences[0], '.');
            }
        }
        return $text;
    }

    /**
     * Remove duplicates, very short items and bare headings.
     *
     * @param array $items
     * @return string[]
     */
    private function clean_evidence_array(array $items): array {
        $cleaned = [];
        $seen = [];
        foreach ($items as $item) {
            $key = \core_text::strtolower(trim((string) $item));
            if ($key === '' || isset($seen[$key]) || \core_text::strlen($key) < 5) {
                continue;
            }
            if (preg_match('/^(key|principles|techniques|requirements|policies|procedures|statutory|regulatory)\s*$/i', $key)) {
                continue;
            }
            $seen[$key] = true;
            $cleaned[] = trim((string) $item);
        }
        return $cleaned;
    }

    /**
     * Unit title / release date from the REST endpoint (best effort).
     *
     * @param string $code
     * @return array
     */
    private function fetch_rest_metadata(string $code): array {
        $json = $this->http_get(self::REST_BASE . $code, 10);
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return [];
        }
        return [
            'title' => (string) ($data['Title'] ?? $data['title'] ?? ''),
            'releaseDate' => (string) ($data['ReleaseDate'] ?? $data['releaseDate'] ?? ''),
        ];
    }

    /**
     * Fetch the unit from the TGA SOAP web service.
     *
     * @param string $code
     * @return array|null
     */
    private function call_soap_api(string $code): ?array {
        if (!$this->has_credentials()) {
            $this->lasterror = 'nocredentials';
            return null;
        }
        if (!class_exists('\SoapClient')) {
            $this->lasterror = 'nosoap';
            return null;
        }
        try {
            if (!$this->client) {
                $this->client = new \SoapClient(self::WSDL, [
                    'trace' => false,
                    'exceptions' => true,
                    'cache_wsdl' => WSDL_CACHE_BOTH,
                    'connection_timeout' => 30,
                    'soap_version' => SOAP_1_1,
                ]);
                $this->client->__setSoapHeaders([$this->wsse_header()]);
            }
            $request = new \stdClass();
            $request->request = new \stdClass();
            $request->request->Code = $code;
            $request->request->IncludeLegacyData = false;

            $response = $this->client->GetDetails($request);
            $tc = $response->GetDetailsResult ?? $response->TrainingComponent ?? null;
            if (empty($tc)) {
                $this->lasterror = 'notfound';
                return null;
            }
            return $this->normalize_soap_unit($tc);
        } catch (\Throwable $e) {
            $this->lasterror = 'error';
            debugging('TGA SOAP error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * WS-Security UsernameToken header, as required by the TGA web services.
     *
     * @return \SoapHeader
     */
    private function wsse_header(): \SoapHeader {
        $xml = '<wsse:Security xmlns:wsse="' . self::WSSE_NS . '" SOAP-ENV:mustUnderstand="1">'
            . '<wsse:UsernameToken>'
            . '<wsse:Username>' . htmlspecialchars($this->username, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</wsse:Username>'
            . '<wsse:Password Type="' . self::WSSE_PASSWORDTEXT . '">'
            . htmlspecialchars($this->password, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</wsse:Password>'
            . '</wsse:UsernameToken></wsse:Security>';
        return new \SoapHeader(self::WSSE_NS, 'Security', new \SoapVar($xml, XSD_ANYXML), true);
    }

    /**
     * Normalise a SOAP TrainingComponent into the result shape.
     *
     * @param object $tc
     * @return array
     */
    private function normalize_soap_unit($tc): array {
        $unit = [
            'code' => (string) ($tc->Code ?? ''),
            'title' => (string) ($tc->Title ?? ''),
            'releaseDate' => '',
            'description' => (string) ($tc->Description ?? ''),
            'elements' => [],
            'performanceEvidence' => [],
            'knowledgeEvidence' => [],
            'assessmentConditions' => [],
        ];
        $list = function ($value): array {
            return is_array($value) ? $value : ($value === null ? [] : [$value]);
        };
        $releases = $list($tc->Releases->Release ?? null);
        if (!$releases) {
            return $unit;
        }
        $latest = end($releases);
        foreach ($list($latest->UnitElements->UnitElement ?? null) as $element) {
            $el = ['code' => (string) ($element->Code ?? ''), 'name' => (string) ($element->Name ?? ''),
                'performanceCriteria' => [], 'criteria' => []];
            foreach ($list($element->PerformanceCriteria->PerformanceCriterion ?? null) as $pc) {
                $text = is_object($pc) ? (string) ($pc->Name ?? '') : (string) $pc;
                $el['performanceCriteria'][] = $text;
                $el['criteria'][] = ['code' => is_object($pc) ? (string) ($pc->Code ?? '') : '', 'text' => $text];
            }
            $unit['elements'][] = $el;
        }
        foreach (
            ['PerformanceEvidence' => 'performanceEvidence', 'KnowledgeEvidence' => 'knowledgeEvidence',
                'AssessmentConditions' => 'assessmentConditions'] as $from => $to
        ) {
            if (!empty($latest->$from)) {
                $unit[$to] = $this->parse_evidence_list($latest->$from);
            }
        }
        return $unit;
    }

    /**
     * Split an evidence block into lines.
     *
     * @param mixed $text
     * @return string[]
     */
    private function parse_evidence_list($text): array {
        if (is_array($text)) {
            return array_values(array_filter(array_map('strval', $text)));
        }
        $evidence = [];
        foreach (preg_split('/[\r\n]+/', strip_tags((string) $text)) as $line) {
            $line = trim(preg_replace('/^[\-•\*]\s*/u', '', trim($line)));
            if (\core_text::strlen($line) > 3) {
                $evidence[] = $line;
            }
        }
        return $evidence;
    }

    /**
     * Training package code from the unit code (BSBWHS211 -> BSB).
     *
     * @param string $code
     * @return string
     */
    private function extract_package_code(string $code): string {
        return preg_match('/^([A-Z]{2,3})/', $code, $m) ? $m[1] : 'BSB';
    }

    /**
     * HTTP GET through Moodle's curl wrapper (honours proxy and security settings).
     *
     * @param string $url
     * @param int $timeout Seconds.
     * @return string|null Body on HTTP 200, otherwise null.
     */
    private function http_get(string $url, int $timeout): ?string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl(['ignoresecurity' => false]);
        $curl->setopt([
            'CURLOPT_TIMEOUT' => $timeout,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_FOLLOWLOCATION' => true,
            'CURLOPT_USERAGENT' => 'MoodleAssignmentBenchmarks/1.2',
        ]);
        $response = $curl->get($url);
        if ($curl->get_errno() || (int) ($curl->info['http_code'] ?? 0) !== 200 || $response === '') {
            return null;
        }
        return $response;
    }
}
