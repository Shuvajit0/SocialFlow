<?php

namespace App\Support;

use RuntimeException;

/**
 * Makes sure an env file has a non-empty APP_KEY, generating one if needed.
 * Used by `e2e:prepare` so no key has to be committed to .env.e2e.example.
 */
class EnvFileKey
{
    /**
     * Returns the key in the file: the existing one, or a freshly written one.
     */
    public static function ensure(string $path): string
    {
        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        if (preg_match('/^APP_KEY=(.*)$/m', $contents, $m) === 1) {
            $existing = trim($m[1], " \t\r\"'");

            if ($existing !== '') {
                return $existing;
            }
        }

        $key = 'base64:'.base64_encode(random_bytes(32));

        if (preg_match('/^APP_KEY=.*$/m', $contents) === 1) {
            $contents = (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $contents, 1);
        } else {
            $contents = rtrim($contents, "\n").($contents === '' ? '' : "\n").'APP_KEY='.$key."\n";
        }

        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException("Could not write APP_KEY to [{$path}].");
        }

        return $key;
    }
}
