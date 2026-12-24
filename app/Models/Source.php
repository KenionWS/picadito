<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Un lugar donde se publica Bocho (Reddit, TikTok...). Su código va en los links: ?de=<code>, o /start o-<code> en Telegram. */
class Source extends Model
{
    const UPDATED_AT = null;

    public const MAX_CODE = 30;

    protected $guarded = ['id'];

    public static function byCode(?string $code): ?self
    {
        $code = strtolower(trim((string) $code));

        return preg_match('/^[a-z0-9-]{1,'.self::MAX_CODE.'}$/', $code) ? static::where('code', $code)->first() : null;
    }

    /** Un código que se lea bien en el link y que no esté usado. */
    public static function newCode(string $name): string
    {
        $base = trim(substr(Str::slug($name), 0, self::MAX_CODE - 3), '-') ?: 'link';
        for ($code = $base, $n = 2; static::where('code', $code)->exists(); $n++) {
            $code = "$base-$n";
        }

        return $code;
    }
}
