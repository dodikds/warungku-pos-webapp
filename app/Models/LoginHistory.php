<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Catatan setiap kali akun berhasil masuk. */
class LoginHistory extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $appends = ['device'];

    protected $visible = ['id', 'device', 'ip_address', 'created_at'];

    public static function record(User $user, Request $request): void
    {
        static::create([
            'user_id' => $user->id,
            'source' => mb_substr((string) $request->input('device_name', 'web'), 0, 100),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
        ]);
    }

    /** Contoh: "Chrome 159 di Windows". */
    public function getDeviceAttribute(): string
    {
        if ($this->source === 'mobile') {
            return 'Aplikasi ponsel';
        }

        $ua = (string) $this->user_agent;
        // Urutan penting: Edge dan Opera juga menyebut Chrome, Chrome juga menyebut Safari.
        $browsers = ['Edge' => 'Edg(?:e|A|iOS)?', 'Opera' => 'OPR', 'Samsung Internet' => 'SamsungBrowser', 'Firefox' => '(?:Firefox|FxiOS)', 'Chrome' => '(?:Chrome|CriOS)', 'Safari' => 'Version(?=\/\S+.*Safari)'];
        $systems = ['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac' => 'Macintosh', 'ChromeOS' => 'CrOS', 'Linux' => 'Linux'];

        $browser = 'Browser web';
        foreach ($browsers as $name => $pattern) {
            if (preg_match("/$pattern\/(\d+)/", $ua, $m)) {
                $browser = "$name $m[1]";
                break;
            }
        }
        foreach ($systems as $name => $needle) {
            if (str_contains($ua, $needle)) {
                return "$browser di $name";
            }
        }

        return $browser;
    }
}
