<?php

namespace TryHackX\ThumbSliders\Thumbs;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * @property int         $id
 * @property string      $url_hash
 * @property string      $url
 * @property int|null    $post_id
 * @property int         $state
 * @property string|null $path
 * @property int|null    $width
 * @property int|null    $height
 * @property int         $tries
 * @property Carbon|null $failed_since
 * @property Carbon|null $checked_at
 * @property Carbon      $created_at
 */
class Thumb extends AbstractModel
{
    public const WAITING = 0;
    public const READY = 1;
    public const DEAD = 2;

    protected $table = 'tryhackx_thumbs';

    protected $guarded = [];

    protected $casts = [
        'post_id' => 'int',
        'state' => 'int',
        'width' => 'int',
        'height' => 'int',
        'tries' => 'int',
        'failed_since' => 'datetime',
        'checked_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public static function hash(string $url): string
    {
        return sha1($url);
    }
}
