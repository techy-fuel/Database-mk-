<?php

namespace App\Support\Backup;

use Generator;
use RuntimeException;

/**
 * An encrypted file written and read in small pieces, so that nothing readable ever lies on the disk.
 * Anyone with the public key can write one; only the private key opens it. Cut-off or changed files are noticed.
 *
 * Layout: mark, sealed file key, stream header, then frames of 4 bytes length and encrypted, compressed text.
 * The first letter of a frame says what it is: Q one SQL statement, F the name of a file, D a piece of that file.
 */
final class BackupFile
{
    private const MARK = "MAAHAD1\n";

    private const PIECE = 1 << 20;

    /** @return array{string, string} private and public key */
    public static function newKeys(): array
    {
        $pair = sodium_crypto_box_keypair();

        return [base64_encode($pair), base64_encode(sodium_crypto_box_publickey($pair))];
    }

    /** @param iterable<array{string, string}> $frames */
    public static function write(string $path, string $publicKey, iterable $frames): void
    {
        $public = base64_decode($publicKey, true);
        if ($public === false || strlen($public) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new RuntimeException('BACKUP_PUBLIC_KEY is missing or damaged. Run: php artisan app:backup-key');
        }
        $file = fopen($path, 'xb') ?: throw new RuntimeException("Cannot write $path");
        chmod($path, 0600);
        $put = function (string $bytes) use ($file) {
            if (fwrite($file, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('The backup could not be written completely. Is the disk full?');
            }
        };

        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $put(self::MARK.sodium_crypto_box_seal($key, $public).$header);
        $frame = function (string $text, int $tag) use (&$state, $put) {
            $secret = sodium_crypto_secretstream_xchacha20poly1305_push($state, gzcompress($text, 6), '', $tag);
            $put(pack('N', strlen($secret)).$secret);
        };
        foreach ($frames as [$type, $text]) {
            $frame($type.$text, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
        }
        $frame('E', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        if (! fflush($file) || ! fclose($file)) {
            throw new RuntimeException('The backup could not be written completely.');
        }
    }

    /** @return Generator<array{string, string}> */
    public static function read(string $path, string $privateKey): Generator
    {
        $file = fopen($path, 'rb') ?: throw new RuntimeException("Cannot read $path");
        $take = function (int $length) use ($file) {
            $bytes = stream_get_contents($file, $length);

            return strlen((string) $bytes) === $length ? $bytes : throw new RuntimeException('The backup is damaged or incomplete.');
        };
        if ($take(strlen(self::MARK)) !== self::MARK) {
            throw new RuntimeException('This is not a backup of this system.');
        }
        $pair = base64_decode(trim($privateKey), true);
        $sealed = $take(SODIUM_CRYPTO_BOX_SEALBYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
        $key = $pair !== false && strlen($pair) === SODIUM_CRYPTO_BOX_KEYPAIRBYTES ? sodium_crypto_box_seal_open($sealed, $pair) : false;
        if ($key === false) {
            throw new RuntimeException('This private key does not belong to this backup.');
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($take(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
        do {
            $length = unpack('N', $take(4))[1];
            $opened = $length > 1 << 28 ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $take($length));
            $text = $opened === false ? false : gzuncompress($opened[0]);
            if ($text === false) {
                throw new RuntimeException('The backup is damaged or incomplete.');
            }
            if ($opened[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                yield [$text[0], substr($text, 1)];
            }
        } while ($opened[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        fclose($file);
    }

    /** @return Generator<array{string, string}> */
    public static function file(string $path, string $name): Generator
    {
        // A file deleted since the folder was listed is no reason to have no backup.
        if (is_file($path) && ($file = @fopen($path, 'rb'))) {
            yield ['F', $name];
            while (($piece = fread($file, self::PIECE)) !== false && $piece !== '') {
                yield ['D', $piece];
            }
            fclose($file);
        }
    }
}
