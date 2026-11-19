<?php

namespace App\Models;

use App\Enums\NoteVisibility;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'content',
    'visibility',
    'is_pinned',
    'tags',
    'archived_at',
])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $appends = [
        'rendered_html',
        'created_at_label',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => NoteVisibility::class,
            'is_pinned' => 'boolean',
            'tags' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<NoteAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(NoteAttachment::class);
    }

    /**
     * @return list<string>
     */
    public static function extractTags(?string $content): array
    {
        if (! $content) {
            return [];
        }

        preg_match_all('/#([\p{L}\p{N}_-]+)/u', $content, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    public function getRenderedHtmlAttribute(): string
    {
        return Str::markdown($this->content ?? '', [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    public function getCreatedAtLabelAttribute(): string
    {
        return $this->created_at?->diffForHumans() ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(?User $viewer = null): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user' => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ],
            'content' => $this->content,
            'rendered_html' => $this->rendered_html,
            'visibility' => [
                'value' => $this->visibility->value,
                'label' => $this->visibility->label(),
                'badge_class' => $this->visibility->badgeClass(),
            ],
            'is_pinned' => (bool) $this->is_pinned,
            'is_archived' => $this->archived_at !== null,
            'tags' => $this->tags ?? [],
            'created_at' => $this->created_at?->toISOString(),
            'created_at_label' => $this->created_at_label,
            'is_owner' => $viewer ? (int) $this->user_id === (int) $viewer->id : false,
            'attachments' => $this->attachments->map(fn (NoteAttachment $att): array => [
                'id' => $att->id,
                'file_name' => $att->file_name,
                'file_size' => $att->file_size,
                'human_size' => $att->human_size,
                'mime_type' => $att->mime_type,
                'is_image' => str_starts_with($att->mime_type ?? '', 'image/'),
                'url' => $att->url,
            ])->values()->all(),
        ];
    }
}
