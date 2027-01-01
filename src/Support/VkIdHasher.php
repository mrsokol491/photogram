<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class VkIdHasher
{
    public static function hash(int|string $vkId): string
    {
        $salt = (string) app_config()['security']['vk_id_hash_salt'];
        if (mb_strlen($salt) < 32) {
            throw new RuntimeException('VK_ID_HASH_SALT отсутствует или короче 32 символов');
        }
        return hash_hmac('sha256', (string) $vkId, $salt);
    }
}
