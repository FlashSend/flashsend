<?php

namespace App\Support;

/** Scrive una variabile nel file .env, sostituendola se c'è già. */
final class EnvFile
{
    public static function set(string $key, string $value): void
    {
        $path = app()->environmentFilePath();
        $content = is_file($path) ? (string) file_get_contents($path) : '';
        $line = $key.'='.(preg_match('/^[A-Za-z0-9_.-]*$/', $value) ? $value : '"'.addcslashes($value, '"\\$').'"');
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

        file_put_contents($path, preg_match($pattern, $content)
            ? preg_replace_callback($pattern, fn () => $line, $content)
            : rtrim($content)."\n{$line}\n");
    }
}
