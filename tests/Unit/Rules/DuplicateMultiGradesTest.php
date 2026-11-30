<?php

use App\Rules\DuplicateMultiGrades;

test('aceita turma multisseriada com séries diferentes', function () {
    $grades = [
        ['serie_id' => 1],
        ['serie_id' => 2],
        ['serie_id' => 3],
    ];

    expect((new DuplicateMultiGrades)->passes('multiseriada', $grades))->toBeTrue();
});

test('recusa turma multisseriada com a mesma série repetida', function () {
    $grades = [
        ['serie_id' => 1],
        ['serie_id' => 2],
        ['serie_id' => 1],
    ];

    expect((new DuplicateMultiGrades)->passes('multiseriada', $grades))->toBeFalse();
});

test('explica que não dá para repetir séries na turma multisseriada', function () {
    expect((new DuplicateMultiGrades)->message())
        ->toBe('Não é possível adicionar séries iguais em turmas multisseriadas.');
});

test('aceita a lista vazia, pois não há série repetida', function () {
    expect((new DuplicateMultiGrades)->passes('multiseriada', []))->toBeTrue();
});

test('considera repetida a mesma série vinda como texto e como número', function () {
    $grades = [
        ['serie_id' => 1],
        ['serie_id' => '1'],
    ];

    expect((new DuplicateMultiGrades)->passes('multiseriada', $grades))->toBeFalse();
});
