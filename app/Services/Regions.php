<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Daftar provinsi sampai kelurahan dari wilayah.id (kode Kemendagri), disimpan di cache setelah diambil sekali. */
class Regions
{
    private const LEVELS = ['provinces', 'regencies', 'districts', 'villages'];

    /**
     * Wilayah di bawah $parent: kosong = provinsi, "35" = kota, "35.04" = kecamatan, "35.04.16" = kelurahan.
     *
     * @return list<array{code: string, name: string}>
     */
    public static function children(string $parent = ''): array
    {
        return Cache::remember("regions:$parent", now()->addDays(90), function () use ($parent) {
            $level = self::LEVELS[$parent === '' ? 0 : substr_count($parent, '.') + 1];
            $response = Http::timeout(15)->connectTimeout(5)
                // PHP di Windows sering tidak punya daftar CA; pakai milik sistem operasi.
                ->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]])
                ->get("https://wilayah.id/api/$level".($parent === '' ? '' : "/$parent").'.json');
            if ($response->notFound()) {
                return [];
            }

            return array_map(fn ($r) => ['code' => (string) $r['code'], 'name' => (string) $r['name']], $response->throw()->json('data'));
        });
    }

    /** "Kel Ngentrong, Kec Campurdarat, Kabupaten Tulungagung, Prov Jawa Timur", atau null bila kodenya tidak ada. */
    public static function label(string $village): ?string
    {
        $names = [];
        foreach (['Prov ' => 2, '' => 5, 'Kec ' => 8, 'Kel ' => 13] as $prefix => $length) {
            $code = substr($village, 0, $length);
            $parent = $length === 2 ? '' : substr($village, 0, $length === 13 ? 8 : $length - 3);
            $found = collect(self::children($parent))->firstWhere('code', $code);
            if (! $found) {
                return null;
            }
            array_unshift($names, $prefix.$found['name']);
        }

        return implode(', ', $names);
    }

    /** Seperti label(), tetapi menjawab permintaan dengan galat bila kodenya salah atau data belum bisa diambil. */
    public static function resolve(string $village): string
    {
        try {
            $label = self::label($village);
        } catch (Throwable $e) {
            report($e);
            abort(503, 'Data wilayah belum bisa diambil. Coba lagi sebentar.');
        }

        return $label ?? throw ValidationException::withMessages(['village_code' => 'Wilayah tidak ditemukan.']);
    }
}
