<?php

use App\Setting;
use App\Support\View\SettingView;
use Tests\TestCase;

uses(TestCase::class);

test('escolhe a view do input pelo tipo da configuração', function (string $type, string $view) {
    $input = (new SettingView)->makeInput('config', 'Descrição', $type, 'chave', 'valor', true, 'Dica', 10);

    expect($input->name())->toBe($view);
})->with([
    [Setting::TYPE_STRING, 'settings.string-input'],
    [Setting::TYPE_INTEGER, 'settings.integer-input'],
    [Setting::TYPE_FLOAT, 'settings.float-input'],
    [Setting::TYPE_BOOLEAN, 'settings.boolean-input'],
]);

test('usa o input de texto quando o tipo não é conhecido', function (string $type) {
    $input = (new SettingView)->makeInput('config', 'Descrição', $type, 'chave', 'valor', true, 'Dica', 10);

    expect($input->name())->toBe('settings.string-input');
})->with([
    'tipo inexistente' => 'xpto',
    'tipo vazio' => '',
]);

test('repassa os dados da configuração para a view', function () {
    $input = (new SettingView)->makeInput('config', 'Descrição', Setting::TYPE_STRING, 'chave', 'valor', false, 'Dica', 10);

    expect($input->getData())->toBe([
        'id' => 'config',
        'description' => 'Descrição',
        'key' => 'chave',
        'value' => 'valor',
        'enabled' => false,
        'hint' => 'Dica',
        'maxlength' => 10,
    ]);
});

test('só o input de texto recebe o tamanho máximo', function (string $type) {
    $input = (new SettingView)->makeInput('config', 'Descrição', $type, 'chave', '1', true, 'Dica', 10);

    expect($input->getData())->not->toHaveKey('maxlength');
})->with([
    Setting::TYPE_INTEGER,
    Setting::TYPE_FLOAT,
    Setting::TYPE_BOOLEAN,
]);
