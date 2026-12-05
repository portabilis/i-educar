<?php

use Database\Factories\LegacyUserFactory;

beforeEach(function () {
    $this->user = LegacyUserFactory::new()->admin()->create();
    $this->actingAs($this->user);
});

test('o cadastro de pessoa física carrega o WebcamCapture e inicializa o campo photo', function () {
    $this->get('/intranet/atendidos_cad.php')
        ->assertOk()
        ->assertSee('WebcamCapture.js', false)
        ->assertSee("WebcamCapture.init('photo');", false);
});

test('os meus dados carregam o WebcamCapture e inicializam o campo file', function () {
    $this->get('/intranet/meusdados.php')
        ->assertOk()
        ->assertSee('WebcamCapture.js', false)
        ->assertSee("WebcamCapture.init('file');", false);
});

test('o cadastro de aluno carrega o WebcamCapture e inicializa o campo foto', function () {
    $this->get('/module/Cadastro/aluno')
        ->assertOk()
        ->assertSee('WebcamCapture.js', false)
        ->assertSee("WebcamCapture.init('foto');", false);
});

test('o script é publicado e carrega em produção', function () {
    expect(file_exists(public_path('vendor/legacy/Cadastro/Assets/Javascripts/WebcamCapture.js')))
        ->toBeTrue()
        ->and(filesize(public_path('vendor/legacy/Cadastro/Assets/Javascripts/WebcamCapture.js')))->toBeGreaterThan(1000);
});
