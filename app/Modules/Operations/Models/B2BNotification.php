<?php

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class B2BNotification extends Model
{
    use HasUuids;

    protected $table = 'rt_b2b_notifications';

    protected $fillable = [
        'company_id',
        'user_id',
        'type',
        'title_en',
        'title_ar',
        'body_en',
        'body_ar',
        'data',
        'action_url',
        'deduplication_key',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,

            'title' => [
                'en' => $this->title_en,
                'ar' => $this->title_ar,
            ],

            'body' => [
                'en' => $this->body_en,
                'ar' => $this->body_ar,
            ],

            'data' => $this->data ?? [],
            'action_url' => $this->action_url,

            'is_read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toISOString(),

            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}