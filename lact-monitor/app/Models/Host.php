<?php

namespace App\Models;

use Database\Factories\HostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Host extends Model
{
    /** @use HasFactory<HostFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'host',
        'port',
        'user',
        'password',
        'use_sudo',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'use_sudo' => 'boolean',
            'port' => 'integer',
        ];
    }

    /**
     * The GPUs subscribed to persistent notifications for on this host.
     *
     * @return HasMany<NotifiedGpu, $this>
     */
    public function notifiedGpus(): HasMany
    {
        return $this->hasMany(NotifiedGpu::class);
    }

    /**
     * A label like "samuele@100.101.102.103:22" for list subtitles.
     */
    public function endpointLabel(): string
    {
        return $this->user.'@'.$this->host.($this->port !== 22 ? ':'.$this->port : '');
    }
}
