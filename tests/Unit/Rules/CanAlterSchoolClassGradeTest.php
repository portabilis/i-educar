<?php

use App\Models\LegacySchoolClass;
use App\Rules\CanAlterSchoolClassGrade;
use Database\Factories\LegacyEnrollmentFactory;
use Database\Factories\LegacyGradeFactory;
use Database\Factories\LegacyRegistrationFactory;
use Database\Factories\LegacySchoolClassFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class);

function enturmarNaSerieDaTurma(LegacySchoolClass $schoolClass, int $ativo = 1, ?int $serie = null): void
{
    LegacyEnrollmentFactory::new()->create([
        'ref_cod_turma' => $schoolClass,
        'ref_cod_matricula' => LegacyRegistrationFactory::new()->create([
            'ref_ref_cod_serie' => $serie ?? $schoolClass->ref_ref_cod_serie,
        ]),
        'ativo' => $ativo,
    ]);
}

test('aceita trocar a série de uma turma sem matrículas', function () {
    $schoolClass = LegacySchoolClassFactory::new()->create();
    $schoolClass->ref_ref_cod_serie = LegacyGradeFactory::new()->create()->getKey();

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeTrue();
});

test('recusa trocar a série de uma turma com matrícula ativa na série antiga', function () {
    $schoolClass = LegacySchoolClassFactory::new()->create();
    enturmarNaSerieDaTurma($schoolClass);
    $schoolClass->ref_ref_cod_serie = LegacyGradeFactory::new()->create()->getKey();

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeFalse();
});

test('explica que a série não pode mudar porque há matrículas vinculadas', function () {
    expect((new CanAlterSchoolClassGrade)->message())
        ->toBe('Não é possível alterar a série da turma pois a mesma possui matrículas vinculadas.');
});

test('aceita manter a mesma série mesmo com matrículas ativas', function () {
    $schoolClass = LegacySchoolClassFactory::new()->create();
    enturmarNaSerieDaTurma($schoolClass);

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeTrue();
});

test('aceita qualquer série no cadastro de uma turma nova', function () {
    $schoolClass = new LegacySchoolClass([
        'ref_ref_cod_serie' => LegacyGradeFactory::new()->create()->getKey(),
    ]);

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeTrue();
});

test('não valida turma multisseriada, que é conferida em outro lugar', function () {
    $schoolClass = LegacySchoolClassFactory::new()->create();
    enturmarNaSerieDaTurma($schoolClass);
    $schoolClass->multiseriada = true;
    $schoolClass->ref_ref_cod_serie = LegacyGradeFactory::new()->create()->getKey();

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeTrue();
});

test('ignora enturmações inativas ao trocar a série', function () {
    $schoolClass = LegacySchoolClassFactory::new()->create();
    enturmarNaSerieDaTurma($schoolClass, ativo: 0);
    $schoolClass->ref_ref_cod_serie = LegacyGradeFactory::new()->create()->getKey();

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeTrue();
});

test('ignora matrículas ativas de outra série ao trocar a série', function () {
    $schoolClass = LegacySchoolClassFactory::new()->create();
    $outraSerie = LegacyGradeFactory::new()->create()->getKey();
    enturmarNaSerieDaTurma($schoolClass, serie: $outraSerie);
    $schoolClass->ref_ref_cod_serie = $outraSerie;

    expect((new CanAlterSchoolClassGrade)->passes('turma', $schoolClass))->toBeTrue();
});
