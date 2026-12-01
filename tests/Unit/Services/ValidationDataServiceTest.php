<?php

use App\Services\ValidationDataService;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->service = new ValidationDataService;
});

// verifyQuantityByKey: diz se há MAIS de $quantity itens com a chave === true.

test('conta como marcado só o item com a chave exatamente true', function () {
    $data = [
        ['principal' => true],
        ['principal' => 1],
        ['principal' => 'true'],
        ['principal' => '1'],
        ['principal' => false],
        ['principal' => null],
    ];

    expect($this->service->verifyQuantityByKey($data, 'principal', 0))->toBeTrue()
        ->and($this->service->verifyQuantityByKey($data, 'principal', 1))->toBeFalse();
});

test('informa se a quantidade de marcados passa do limite', function (array $flags, int $quantity, bool $expected) {
    $data = array_map(fn ($flag) => ['principal' => $flag], $flags);

    expect($this->service->verifyQuantityByKey($data, 'principal', $quantity))->toBe($expected);
})->with([
    'nenhum marcado, limite 0' => [[false, false], 0, false],
    'um marcado, limite 0' => [[true, false], 0, true],
    'um marcado, limite 1' => [[true, false], 1, false],
    'dois marcados, limite 1' => [[true, true, false], 1, true],
    'dois marcados, limite 2' => [[true, true], 2, false],
]);

test('não encontra marcados numa lista vazia', function () {
    expect($this->service->verifyQuantityByKey([], 'principal', 0))->toBeFalse();
});

test('olha apenas a chave informada', function () {
    $data = [
        ['principal' => false, 'outra' => true],
        ['principal' => false, 'outra' => true],
    ];

    expect($this->service->verifyQuantityByKey($data, 'principal', 0))->toBeFalse()
        ->and($this->service->verifyQuantityByKey($data, 'outra', 1))->toBeTrue();
});

// verifyDataContainsDuplicatesByKey: apesar do nome, devolve true quando os
// valores da chave são todos DISTINTOS e false quando há algum repetido.

test('devolve true quando não há valores repetidos na chave', function () {
    $data = [
        ['codAluno' => 1],
        ['codAluno' => 2],
        ['codAluno' => 3],
    ];

    expect($this->service->verifyDataContainsDuplicatesByKey($data, 'codAluno'))->toBeTrue();
});

test('devolve false quando há valor repetido na chave', function () {
    $data = [
        ['codAluno' => 1],
        ['codAluno' => 2],
        ['codAluno' => 1],
    ];

    expect($this->service->verifyDataContainsDuplicatesByKey($data, 'codAluno'))->toBeFalse();
});

test('trata como repetidos o mesmo código em int e em string', function () {
    $data = [
        ['codAluno' => 10],
        ['codAluno' => '10'],
    ];

    expect($this->service->verifyDataContainsDuplicatesByKey($data, 'codAluno'))->toBeFalse();
});

test('ignora repetições em outras chaves', function () {
    $data = [
        ['codAluno' => 1, 'aluno_principal' => true],
        ['codAluno' => 2, 'aluno_principal' => true],
    ];

    expect($this->service->verifyDataContainsDuplicatesByKey($data, 'codAluno'))->toBeTrue();
});

test('considera sem repetições uma lista vazia ou com um item', function (array $data) {
    expect($this->service->verifyDataContainsDuplicatesByKey($data, 'codAluno'))->toBeTrue();
})->with([
    'vazia' => [[]],
    'um item' => [[['codAluno' => 1]]],
]);
