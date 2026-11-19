<?php

use App\Enums\NoteVisibility;
use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('tamu diarahkan ke login saat membuka halaman catatan', function () {
    $this->get('/notes')->assertRedirect('/login');
});

test('staf dapat melihat halaman catatan', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/notes')
        ->assertOk()
        ->assertSee('notes-app');
});

test('staf dapat membuat catatan baru dengan tag dan lampiran', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $file = UploadedFile::fake()->image('diagram.png');

    $response = $this->actingAs($user)->postJson('/notes', [
        'content' => 'Riset implementasi cache #performance #redis untuk optimasi query.',
        'visibility' => 'private',
        'is_pinned' => true,
        'attachments' => [$file],
    ]);

    $response->assertCreated();
    $data = $response->json('note');

    expect($data['content'])->toContain('Riset implementasi cache')
        ->and($data['is_pinned'])->toBeTrue()
        ->and($data['tags'])->toEqual(['performance', 'redis'])
        ->and($data['visibility']['value'])->toBe('private')
        ->and($data['attachments'])->toHaveCount(1);

    $this->assertDatabaseHas('notes', [
        'user_id' => $user->id,
        'is_pinned' => true,
        'visibility' => NoteVisibility::PRIVATE->value,
    ]);
});

test('staf dapat memperbarui catatan miliknya', function () {
    $user = User::factory()->create();
    $note = Note::create([
        'user_id' => $user->id,
        'content' => 'Catatan lama',
        'visibility' => NoteVisibility::PRIVATE->value,
        'is_pinned' => false,
    ]);

    $response = $this->actingAs($user)->putJson("/notes/{$note->id}", [
        'content' => 'Catatan diperbarui #updated',
        'visibility' => 'team',
    ]);

    $response->assertOk();

    $note->refresh();
    expect($note->content)->toBe('Catatan diperbarui #updated')
        ->and($note->visibility)->toBe(NoteVisibility::TEAM)
        ->and($note->tags)->toEqual(['updated']);
});

test('staf tidak dapat mengubah catatan milik orang lain', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $note = Note::create([
        'user_id' => $user1->id,
        'content' => 'Catatan rahasia user 1',
        'visibility' => NoteVisibility::PRIVATE->value,
        'is_pinned' => false,
    ]);

    $this->actingAs($user2)
        ->putJson("/notes/{$note->id}", [
            'content' => 'Coba ubah',
            'visibility' => 'team',
        ])
        ->assertForbidden();
});

test('staf dapat menghapus catatan miliknya', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $note = Note::create([
        'user_id' => $user->id,
        'content' => 'Catatan akan dihapus',
        'visibility' => NoteVisibility::PRIVATE->value,
    ]);

    $this->actingAs($user)
        ->deleteJson("/notes/{$note->id}")
        ->assertOk();

    $this->assertDatabaseMissing('notes', ['id' => $note->id]);
});

test('staf dapat toggle pin dan arsip catatan', function () {
    $user = User::factory()->create();
    $note = Note::create([
        'user_id' => $user->id,
        'content' => 'Catatan pin',
        'visibility' => NoteVisibility::PRIVATE->value,
        'is_pinned' => false,
    ]);

    // Pin
    $this->actingAs($user)
        ->postJson("/notes/{$note->id}/pin")
        ->assertOk()
        ->assertJson(['success' => true, 'is_pinned' => true]);

    expect($note->fresh()->is_pinned)->toBeTrue();

    // Archive
    $this->actingAs($user)
        ->postJson("/notes/{$note->id}/archive")
        ->assertOk()
        ->assertJson(['success' => true, 'is_archived' => true]);

    expect($note->fresh()->archived_at)->not->toBeNull();
});

test('catatan tim terlihat oleh staf lain sedangkan catatan privat tidak terlihat', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    Note::create([
        'user_id' => $user1->id,
        'content' => 'Catatan Tim dari User 1 #shared',
        'visibility' => NoteVisibility::TEAM->value,
    ]);

    Note::create([
        'user_id' => $user1->id,
        'content' => 'Catatan Privat User 1 #secret',
        'visibility' => NoteVisibility::PRIVATE->value,
    ]);

    // User 2 fetches team notes
    $response = $this->actingAs($user2)
        ->getJson('/notes?scope=team')
        ->assertOk();

    $notes = $response->json('notes');
    expect($notes)->toHaveCount(1)
        ->and($notes[0]['content'])->toContain('Catatan Tim dari User 1');
});
