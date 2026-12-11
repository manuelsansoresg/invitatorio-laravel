<?php

use App\Livewire\InvitationEditor;
use App\Models\Invitacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('an assigned client can open and autosave a cloned invitation without a template or subscription', function () {
    $client = User::factory()->create(['role' => User::ROLE_CLIENT]);
    $invitation = Invitacion::create(['nombre' => 'Lucely', 'apellido_paterno' => 'Demo', 'ruta' => 'boda/lucely', 'user_id' => $client->id, 'estado' => 'publicada']);
    $this->actingAs($client)->get(route('panel.invitaciones.index'))->assertOk()
        ->assertSee(route('panel.invitaciones.edit', $invitation), false)->assertSee('Sin vencimiento');
    $this->get(route('panel.invitaciones.edit', $invitation))->assertOk()->assertDontSee('Vencimiento de la invitación');
    Livewire::actingAs($client)->test(InvitationEditor::class, ['invitacion' => $invitation])
        ->set('form.titulo', 'Bodas de oro')->assertHasNoErrors()
        ->set('form.fecha_caducidad', '2027-01-01')->assertHasNoErrors();
    expect($invitation->fresh()->titulo)->toBe('Bodas de oro')
        ->and($invitation->fresh()->fecha_caducidad)->toBeNull();
});

test('other clients and guests cannot edit and reassigned owners lose access', function () {
    $owner = User::factory()->create(['role' => User::ROLE_CLIENT]);
    $other = User::factory()->create(['role' => User::ROLE_CLIENT]);
    $invitation = Invitacion::create(['nombre' => 'Lucely', 'apellido_paterno' => 'Demo', 'ruta' => 'lucely', 'user_id' => $owner->id]);
    $this->get(route('panel.invitaciones.edit', $invitation))->assertRedirect('/login');
    $this->actingAs($other)->get(route('panel.invitaciones.edit', $invitation))->assertForbidden();
    $editor = Livewire::actingAs($owner)->test(InvitationEditor::class, ['invitacion' => $invitation]);
    $invitation->update(['user_id' => $other->id]);
    $editor->set('form.titulo', 'Forbidden')->assertForbidden();
    expect($invitation->fresh()->titulo)->not->toBe('Forbidden');
});

test('an administrator can change or remove expiry and restore an expired invitation', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $invitation = Invitacion::create(['nombre' => 'Lucely', 'apellido_paterno' => 'Demo', 'ruta' => 'lucely', 'estado' => 'vencida', 'fecha_caducidad' => now()->subDay()]);
    $editor = Livewire::actingAs($admin)->test(InvitationEditor::class, ['invitacion' => $invitation]);
    $editor->set('form.fecha_caducidad', now()->addYear()->toDateString())->assertHasNoErrors();
    expect($invitation->fresh()->estado)->toBe('publicada')->and($invitation->fresh()->estaVencida())->toBeFalse();
    $editor->set('form.fecha_caducidad', '')->assertHasNoErrors();
    expect($invitation->fresh()->fecha_caducidad)->toBeNull();
});

test('admins can remove users and preserve invitations while the protected account cannot be removed or renamed', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $user = User::factory()->create(['role' => User::ROLE_CLIENT]);
    $protected = User::factory()->create(['role' => User::ROLE_ADMIN, 'email' => 'manuelsansoresg@gmail.com']);
    $invitation = Invitacion::create(['nombre' => 'Lucely', 'apellido_paterno' => 'Demo', 'ruta' => 'lucely', 'user_id' => $user->id]);
    $this->actingAs($admin)->delete(route('admin.users.destroy', $user))->assertRedirect(route('admin.users.index'));
    expect(User::find($user->id))->toBeNull()->and($invitation->fresh()->user_id)->toBeNull();
    $this->delete(route('admin.users.destroy', $protected))->assertForbidden();
    $this->put(route('admin.users.update', $protected), ['name' => 'Manuel', 'email' => 'changed@example.com', 'role' => User::ROLE_ADMIN, 'activo' => true])->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CLIENT]))
        ->delete(route('admin.users.destroy', $admin))->assertForbidden();
});
