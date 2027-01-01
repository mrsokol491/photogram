<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class VkClient
{
    private const MIN_INTERVAL_US = 340000;
    private const MAX_RETRIES = 3;
    private const VK_TOO_MANY_REQUESTS = 6;

    public static function exchangeCode(string $code, string $codeVerifier, string $deviceId): array
    {
        $vk = app_config()['vk'];
        $fields = [
            'grant_type' => 'authorization_code',
            'client_id' => (string) $vk['client_id'],
            'client_secret' => (string) $vk['client_secret'],
            'redirect_uri' => (string) $vk['redirect_uri'],
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'device_id' => $deviceId,
        ];
        return self::postForm((string) $vk['token_url'], $fields, []);
    }

    public static function userInfo(string $accessToken): array
    {
        $vk = app_config()['vk'];
        return self::postForm(
            (string) $vk['user_info_url'],
            ['client_id' => (string) $vk['client_id']],
            ['Authorization: Bearer ' . $accessToken]
        );
    }

    public static function call(string $method, array $params, string $accessToken): array
    {
        $vk = app_config()['vk'];
        $url = rtrim((string) $vk['api_base_url'], '/') . '/' . $method;
        $fields = $params;
        $fields['v'] = (string) $vk['api_version'];
        $fields['access_token'] = $accessToken;

        $attempt = 0;
        while (true) {
            self::throttle();
            $decoded = self::postForm($url, $fields, []);
            $errorCode = $decoded['error']['error_code'] ?? null;
            if ($errorCode === self::VK_TOO_MANY_REQUESTS && $attempt < self::MAX_RETRIES) {
                $attempt++;
                usleep(400000 * $attempt);
                continue;
            }
            return $decoded;
        }
    }

    private static function throttle(): void
    {
        $file = PROJECT_ROOT . '/storage/vk-throttle.state';
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            return;
        }
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            return;
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }
            $last = (float) stream_get_contents($handle);
            $waitUs = (int) (($last + self::MIN_INTERVAL_US / 1000000 - microtime(true)) * 1000000);
            if ($waitUs > 0) {
                usleep($waitUs);
            }
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) microtime(true));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    private static function postForm(string $url, array $fields, array $headers): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Не удалось инициализировать cURL');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => array_merge(
                ['Content-Type: application/x-www-form-urlencoded'],
                $headers
            ),
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Ошибка HTTP-запроса к VK: ' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Некорректный JSON от VK (HTTP ' . $status . ')');
        }
        return $decoded;
    }
}
