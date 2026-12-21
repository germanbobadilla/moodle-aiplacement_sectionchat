<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace aiplacement_sectionchat\local;

use core\http_client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;

/**
 * Calls the Claude Messages API.
 *
 * The core AI actions run one prompt at a time; a tutor needs a conversation and tools, so this
 * class calls the API directly, through core's HTTP client as the core Anthropic provider does.
 * Responses stay decoded as objects, never arrays, so content blocks go back to the API unchanged
 * during a tool loop: an empty tool input stays {} and thinking blocks keep their exact shape.
 *
 * @package    aiplacement_sectionchat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claude_client {
    /** @var string The Messages API endpoint. */
    const DEFAULT_ENDPOINT = 'https://api.anthropic.com/v1/messages';

    /** @var string The default model. Claude Haiku 5.5 keeps the tutor cheap to run. */
    const DEFAULT_MODEL = 'claude-haiku-5-5';

    /** @var string[] The models an admin can choose, cheapest first. */
    const MODELS = ['claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5'];

    /** @var string API version header. */
    const VERSION = '2026-10-21';

    /** @var string Beta that retries a declined request on Anthropic's recommended fallback model. */
    const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** @var string[] Models that accept the "default" fallback form. */
    const FALLBACK_MODELS = ['claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];

    /** @var int Seconds to wait for a reply. */
    const TIMEOUT = 120;

    /**
     * The API key: this plugin's own setting, else the first enabled Anthropic AI provider.
     *
     * @return string Empty when there is none.
     */
    public static function api_key(): string {
        $own = (string) get_config('aiplacement_sectionchat', 'apikey');
        if ($own !== '') {
            return $own;
        }
        $manager = \core\di::get(\core_ai\manager::class);
        $providers = $manager->get_provider_instances(['provider' => \aiprovider_anthropic\provider::class]);
        foreach ($providers as $provider) {
            if ($provider->enabled && !empty($provider->config['apikey'])) {
                return (string) $provider->config['apikey'];
            }
        }
        return '';
    }

    /**
     * One Messages API call.
     *
     * @param array $system System content blocks.
     * @param array $tools Tool definitions.
     * @param array $messages The conversation.
     * @param bool $notools True to stop Claude calling tools on this request.
     * @return \stdClass The decoded response.
     * @throws \moodle_exception With a message safe to show students.
     */
    public static function create(array $system, array $tools, array $messages, bool $notools = false): \stdClass {
        global $CFG, $USER;
        $apikey = self::api_key();
        if ($apikey === '') {
            throw new \moodle_exception('error_noapikey', 'aiplacement_sectionchat');
        }
        $model = (string) get_config('aiplacement_sectionchat', 'model');
        if (!in_array($model, self::MODELS, true)) {
            $model = self::DEFAULT_MODEL;
        }
        $body = [
            'model' => $model,
            'max_tokens' => (int) get_config('aiplacement_sectionchat', 'maxtokens') ?: 2048,
            'system' => $system,
            'messages' => $messages,
            'output_config' => ['effort' => get_config('aiplacement_sectionchat', 'effort') ?: 'low'],
            // Caches the conversation so far; the system prompt has its own breakpoint.
            'cache_control' => ['type' => 'ephemeral'],
            // A hash, so Anthropic can spot abuse without learning who the student is.
            'metadata' => ['user_id' => hash('sha256', $CFG->siteidentifier . '/' . $USER->id)],
        ];
        if ($tools) {
            $body['tools'] = $tools;
            if ($notools) {
                $body['tool_choice'] = ['type' => 'none'];
            }
        }
        $headers = [
            'Content-Type' => 'application/json',
            'x-api-key' => $apikey,
            'anthropic-version' => self::VERSION,
        ];
        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $body['fallbacks'] = 'default';
            $headers['anthropic-beta'] = self::FALLBACK_BETA;
        }

        $endpoint = get_config('aiplacement_sectionchat', 'endpoint') ?: self::DEFAULT_ENDPOINT;
        $request = new Request('POST', $endpoint, $headers, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $client = \core\di::get(http_client::class);
        try {
            $response = $client->send($request, [
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::TIMEOUT => self::TIMEOUT,
                RequestOptions::CONNECT_TIMEOUT => 15,
            ]);
        } catch (GuzzleException $e) {
            debugging('aiplacement_sectionchat: Claude API unreachable: ' . $e->getMessage(), DEBUG_DEVELOPER);
            throw new \moodle_exception('error_busy', 'aiplacement_sectionchat');
        }

        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        $decoded = json_decode($raw);
        if ($status === 200 && $decoded instanceof \stdClass) {
            return $decoded;
        }
        // Error bodies never contain the key. Admins see the detail; students get a short message.
        debugging("aiplacement_sectionchat: Claude API returned HTTP {$status} (" . ($decoded->error->type ?? 'unknown') . '): ' .
            ($decoded->error->message ?? substr($raw, 0, 500)), DEBUG_DEVELOPER);
        throw new \moodle_exception(
            in_array($status, [408, 429]) || $status >= 500 ? 'error_busy' : 'error_api',
            'aiplacement_sectionchat',
        );
    }
}
