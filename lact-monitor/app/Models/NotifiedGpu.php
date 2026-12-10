<?php

namespace App\Models;

use Database\Factories\NotifiedGpuFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A GPU the user subscribed to persistent notifications for. Identity is the
 * host plus the GPU's PCI id (stable across reboots, unlike its index).
 */
class NotifiedGpu extends Model
{
    /** @use HasFactory<NotifiedGpuFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'host_id',
        'pci_id',
        'gpu_name',
        'notification_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notification_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Host, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Host::class);
    }

    /**
     * The next free Android notification id (ids stay unique per row so two
     * GPUs never overwrite each other's notification).
     */
    public static function nextNotificationId(): int
    {
        return ((int) self::max('notification_id')) + 1;
    }
}
