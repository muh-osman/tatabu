<?php

namespace App\Services\Tracking;

use App\Models\TrafficRule;
use App\Models\TrafficSource;

class TrafficCatalog
{
    public static function seed(): void
    {
        foreach (self::sources() as $name) {
            TrafficSource::query()->firstOrCreate(['name' => $name]);
        }

        foreach (self::rules() as $rule) {
            TrafficRule::query()->updateOrCreate(
                [
                    'kind' => $rule['kind'],
                    'method' => $rule['method'],
                    'match_value' => $rule['match_value'],
                ],
                [
                    'result' => $rule['result'],
                    'priority' => $rule['priority'],
                    'enabled' => true,
                ]
            );
        }
    }

    /**
     * @return list<string>
     */
    public static function sources(): array
    {
        return [
            'Google',
            'TikTok',
            'Snapchat',
            'Meta',
            'Facebook',
            'Instagram',
            'Microsoft',
            'ChatGPT',
            'YouTube',
            'X',
            'WhatsApp',
            'Bing',
            'Perplexity',
            'Gemini',
            'Claude',
            'Telegram',
        ];
    }

    /**
     * @return list<array{kind: string, method: string, match_value: string, result: string, priority: int}>
     */
    public static function rules(): array
    {
        $rules = [];

        $sourceClickIds = [
            'gclid' => 'Google',
            'gbraid' => 'Google',
            'wbraid' => 'Google',
            'ttclid' => 'TikTok',
            'sccid' => 'Snapchat',
            'fbclid' => 'Meta',
            'msclkid' => 'Microsoft',
        ];
        foreach ($sourceClickIds as $match => $result) {
            $rules[] = self::rule('source', 'click_id', $match, $result, 1);
        }

        $sourceUtms = [
            'google' => 'Google',
            'tiktok' => 'TikTok',
            'snapchat' => 'Snapchat',
            'facebook' => 'Facebook',
            'instagram' => 'Instagram',
            'chatgpt' => 'ChatGPT',
            'youtube' => 'YouTube',
            'twitter' => 'X',
            'whatsapp' => 'WhatsApp',
            'bing' => 'Bing',
        ];
        foreach ($sourceUtms as $match => $result) {
            $rules[] = self::rule('source', 'utm', $match, $result, 2);
        }

        $referrers = [
            'google.com' => 'Google',
            'tiktok.com' => 'TikTok',
            'snapchat.com' => 'Snapchat',
            'facebook.com' => 'Facebook',
            'instagram.com' => 'Instagram',
            'chatgpt.com' => 'ChatGPT',
            'chat.openai.com' => 'ChatGPT',
            'youtube.com' => 'YouTube',
            'x.com' => 'X',
            't.co' => 'X',
            'bing.com' => 'Bing',
            'perplexity.ai' => 'Perplexity',
            'gemini.google.com' => 'Gemini',
            'claude.ai' => 'Claude',
            't.me' => 'Telegram',
            'whatsapp.com' => 'WhatsApp',
        ];
        foreach ($referrers as $match => $result) {
            $rules[] = self::rule('source', 'referrer', $match, $result, 3);
        }

        foreach (['gclid', 'gbraid', 'wbraid', 'ttclid', 'sccid', 'msclkid'] as $match) {
            $rules[] = self::rule('type', 'click_id', $match, 'ad', 1);
        }

        foreach (['cpc', 'ppc', 'paid', 'paid_social', 'paid_search', 'cpm'] as $match) {
            $rules[] = self::rule('type', 'utm', $match, 'ad', 2);
        }

        foreach (['organic', 'organic_search', 'organic_social'] as $match) {
            $rules[] = self::rule('type', 'utm', $match, 'organic', 2);
        }

        return $rules;
    }

    /**
     * @return array{kind: string, method: string, match_value: string, result: string, priority: int}
     */
    private static function rule(string $kind, string $method, string $match, string $result, int $priority): array
    {
        return [
            'kind' => $kind,
            'method' => $method,
            'match_value' => $match,
            'result' => $result,
            'priority' => $priority,
        ];
    }
}
