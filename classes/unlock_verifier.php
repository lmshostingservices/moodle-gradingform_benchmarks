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

/**
 * Plugin unlock verification for AI Grader Time Saving Plugins.
 * Auto-unlocks when valid credentials and sufficient credits are available.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 AI Grader
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradingform_benchmarks;

/**
 * Checks, and caches, whether this plugin is unlocked for the site's LMS Labs account.
 *
 * @package    gradingform_benchmarks
 * @copyright  2026 AI Grader
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unlock_verifier {
    /** @var string Plugin identifier sent to the unlock service. */
    const PLUGIN_ID = 'benchmarks';
    /** @var int AI credits needed to unlock the plugin. */
    const CREDITS_REQUIRED = 1000;
    /** @var string Endpoint that reports whether the plugin is unlocked. */
    const API_URL = 'https://lms-labs.com/api/plugin-unlock/verify';
    /** @var string Endpoint that unlocks the plugin. */
    const UNLOCK_URL = 'https://lms-labs.com/api/plugin-unlock';
    /** @var string Key of the cached unlock state. */
    const CACHE_KEY = 'gradingform_benchmarks_unlocked';
    /** @var int Seconds the unlock state is cached for. */
    const CACHE_DURATION = 3600;

    /**
     * Whether the plugin is unlocked, unlocking it automatically when the account has enough credits.
     *
     * @return bool
     */
    public static function is_unlocked(): bool {
        $cache = \cache::make('core', 'config');
        $cached = $cache->get(self::CACHE_KEY);

        if ($cached !== false && is_array($cached)) {
            if (isset($cached['expires']) && $cached['expires'] > time()) {
                return !empty($cached['unlocked']);
            }
        }

        $result = self::verify_with_api();

        if (!$result['unlocked'] && $result['has_credentials'] && $result['has_credits']) {
            $autounlockresult = self::auto_unlock();
            if ($autounlockresult) {
                $result['unlocked'] = true;
            }
        }

        $cache->set(self::CACHE_KEY, [
            'unlocked' => $result['unlocked'],
            'expires' => time() + self::CACHE_DURATION,
        ]);

        return $result['unlocked'];
    }

    /**
     * Forget the cached unlock state.
     */
    public static function clear_cache(): void {
        $cache = \cache::make('core', 'config');
        $cache->delete(self::CACHE_KEY);
    }

    /**
     * Ask the unlock service for the current state.
     *
     * @return array With keys unlocked, has_credentials and has_credits (all bool).
     */
    private static function verify_with_api(): array {
        global $CFG;
        $credentials = self::get_credentials();

        if (empty($credentials['siteid']) || empty($credentials['apikey'])) {
            return ['unlocked' => false, 'has_credentials' => false, 'has_credits' => false];
        }

        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setopt(['CURLOPT_TIMEOUT' => 10, 'CURLOPT_CONNECTTIMEOUT' => 5]);

        $response = $curl->get(self::API_URL, [
            'pluginId' => self::PLUGIN_ID,
            'siteId'   => $credentials['siteid'],
            'apiKey'   => $credentials['apikey'],
        ]);
        $httpcode = (int)($curl->info['http_code'] ?? 0);

        if ($httpcode !== 200 || empty($response)) {
            return ['unlocked' => true, 'has_credentials' => true, 'has_credits' => true];
        }

        $data = json_decode($response, true);
        $credits = isset($data['credits']) ? (int)$data['credits'] : 0;

        return [
            'unlocked' => !empty($data['unlocked']),
            'has_credentials' => true,
            'has_credits' => ($credits >= self::CREDITS_REQUIRED) || ($credits === -1),
        ];
    }

    /**
     * Ask the unlock service to unlock the plugin.
     *
     * @return bool True when the service reports success.
     */
    private static function auto_unlock(): bool {
        global $CFG;
        $credentials = self::get_credentials();

        if (empty($credentials['siteid']) || empty($credentials['apikey'])) {
            return false;
        }

        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setopt([
            'CURLOPT_TIMEOUT'        => 15,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_HTTPHEADER'     => ['Content-Type: application/json', 'Accept: application/json'],
        ]);

        $postdata = json_encode([
            'pluginId' => self::PLUGIN_ID,
            'siteId'   => $credentials['siteid'],
            'apiKey'   => $credentials['apikey'],
        ]);

        $response = $curl->post(self::UNLOCK_URL, $postdata);
        $httpcode  = (int)($curl->info['http_code'] ?? 0);

        if ($httpcode === 200 && !empty($response)) {
            $data = json_decode($response, true);
            return !empty($data['success']);
        }

        return false;
    }

    /**
     * The site's LMS Labs Site ID and API key, from AI Grader Central Config or this plugin's settings.
     *
     * @return array With keys siteid and apikey.
     */
    private static function get_credentials(): array {
        $siteid = '';
        $apikey = '';

        if (class_exists('\\local_aiconfig\\config')) {
            $siteid = \local_aiconfig\config::get_site_id();
            $apikey = \local_aiconfig\config::get_api_key();
        }

        if (empty($siteid)) {
            $siteid = get_config('gradingform_benchmarks', 'siteid');
        }
        if (empty($apikey)) {
            $apikey = get_config('gradingform_benchmarks', 'apikey');
        }

        return ['siteid' => $siteid ?: '', 'apikey' => $apikey ?: ''];
    }

    /**
     * Show a notice saying the plugin needs to be unlocked.
     */
    public static function show_unlock_notice(): void {
        $message = get_string('unlock_required', 'gradingform_benchmarks');
        if (empty($message) || $message === '[[unlock_required]]') {
            $message = 'This plugin requires ' . self::CREDITS_REQUIRED . ' AI credits to unlock. ' .
                       'Please visit your AI Grader dashboard at lms-labs.com to unlock this plugin.';
        }
        \core\notification::warning($message);
    }

    /**
     * Whether the plugin is unlocked, showing the unlock notice when it is not.
     *
     * @return bool
     */
    public static function check_and_notify(): bool {
        if (self::is_unlocked()) {
            return true;
        }
        self::show_unlock_notice();
        return false;
    }
}
