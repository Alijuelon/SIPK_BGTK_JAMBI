<?php

namespace App\Services;

class ManualSigner implements TteSigner
{
    public function sign(string $pdf, string $passphrase, array $context = []): array
    {
        if (substr($pdf, 0, 4) !== '%PDF') {
            return ['success' => false, 'error' => 'Berkas bukan PDF.'];
        }
        if (! preg_match('/\/Sig\b|\/ByteRange\b|signature/i', $pdf)) {
            return ['success' => false, 'error' => 'Tanda tangan digital tidak terdeteksi.'];
        }

        return ['success' => true, 'error' => null];
    }

    public function contentFromZip(string $zipPath, string $filename): string
    {
        $zip = new \ZipArchive;
        abort_unless($zip->open($zipPath) === true, 422, 'ZIP tidak dapat dibuka.');
        $content = $zip->getFromName($filename);
        if (! is_string($content)) {
            $target = basename($filename);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (basename($name) === $target) {
                    $content = $zip->getFromIndex($i);
                    break;
                }
            }
        }
        $zip->close();
        abort_unless(is_string($content), 422, 'PDF tidak ditemukan di ZIP.');

        return $content;
    }

    /** @return array{matched:array<int,string>, unmatched:array<int,string>, invalid:array<int,string>} */
    public function inspectZip(string $zipPath, array $documentNumbers): array
    {
        $zip = new \ZipArchive;
        abort_unless($zip->open($zipPath) === true, 422, 'ZIP tidak dapat dibuka.');
        $result = ['matched' => [], 'unmatched' => [], 'invalid' => []];
        $normalize = fn (string $value) => str_replace(['/', '\\'], '-', $value);
        $expected = [];
        foreach ($documentNumbers as $number) {
            $expected[$normalize((string) $number)] = true;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = basename((string) $zip->getNameIndex($i));
            if (! str_ends_with(strtolower($name), '.pdf')) {
                $result['invalid'][] = $name;

                continue;
            }
            $number = substr($name, 0, -4);
            if (! isset($expected[$normalize($number)])) {
                $result['unmatched'][] = $name;

                continue;
            }
            $content = $zip->getFromIndex($i);
            $check = $this->sign($content ?: '', 'manual');
            if (! $check['success']) {
                $result['invalid'][] = $name;
            } else {
                $result['matched'][] = $name;
            }
        }
        $zip->close();

        return $result;
    }
}
