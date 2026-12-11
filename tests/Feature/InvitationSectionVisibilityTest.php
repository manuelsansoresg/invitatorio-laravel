<?php

use App\Livewire\InvitationEditor;
use App\Models\Invitacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(\App\Models\User::factory()->create(['role' => \App\Models\User::ROLE_ADMIN]));
});

test('the editor can hide and restore dress code and sponsors in the preview and public invitation', function (string $template, array $markers) {
    $invitation = Invitacion::query()->create([
        'nombre' => 'Lucely',
        'apellido_paterno' => 'Demo',
        'ruta' => 'boda-de-oro',
        'template_key' => $template,
        'estado' => 'publicada',
        'disponible' => true,
    ]);

    foreach (array_keys($markers) as $index => $type) {
        $invitation->blocks()->create(['tipo' => $type, 'orden' => $index + 1, 'activo' => true]);
    }

    $editor = Livewire::test(InvitationEditor::class, ['invitacion' => $invitation]);
    $urls = [
        route('invitaciones.show', $invitation),
        route('invitaciones.show', ['invitacion' => $invitation, 'editor_preview' => 1]),
    ];

    foreach ([false, true] as $active) {
        foreach ($markers as $type => $marker) {
            $index = collect($editor->get('blocks'))->search(fn (array $block) => $block['tipo'] === $type);
            $editor->set("blocks.$index.activo", $active)->assertHasNoErrors();
            expect($invitation->blocks()->where('tipo', $type)->firstOrFail()->activo)->toBe($active);
        }

        foreach ($urls as $url) {
            $response = $this->get($url)->assertOk();
            foreach ($markers as $marker) {
                if ($active) {
                    $response->assertSee($marker, false);
                } else {
                    $response->assertDontSee($marker, false);
                }
            }
        }
    }
})->with([
    'Valeria' => ['xv-valeria', ['dress_code' => 'id="dress-code"', 'padrinos' => 'id="padrinos"']],
    'Mariana' => ['xv-mariana', ['dress_code' => 'id="dress-code"', 'padrinos' => 'id="padrinos"']],
    'Instagram' => ['instagram', ['dress_code' => 'data-label="Dress code"', 'padrinos' => 'data-label="Familia"']],
]);
