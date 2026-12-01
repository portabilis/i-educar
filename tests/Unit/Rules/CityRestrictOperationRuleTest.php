<?php

use App\Models\Country;
use App\Rules\CityRestrictOperationRule;
use Database\Factories\CityFactory;
use Database\Factories\CountryFactory;
use Database\Factories\StateFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    $brasil = CountryFactory::new()->create(['id' => Country::BRASIL]);
    $this->brazilianState = StateFactory::new()->create(['country_id' => $brasil]);
    $this->foreignState = StateFactory::new()->create();

    $this->brazilianCity = CityFactory::new()->create(['state_id' => $this->brazilianState]);
    $this->foreignCity = CityFactory::new()->create(['state_id' => $this->foreignState]);
});

test('permite ao poli-institucional alterar município brasileiro', function () {
    $rule = new CityRestrictOperationRule(App_Model_NivelTipoUsuario::POLI_INSTITUCIONAL);

    expect($rule->passes('city', $this->brazilianCity))->toBeTrue();
});

test('não permite aos demais níveis alterar município brasileiro', function (int $accessLevel) {
    $rule = new CityRestrictOperationRule($accessLevel);

    expect($rule->passes('city', $this->brazilianCity))->toBeFalse();
})->with([
    'institucional' => App_Model_NivelTipoUsuario::INSTITUCIONAL,
    'escola' => App_Model_NivelTipoUsuario::ESCOLA,
    'biblioteca' => App_Model_NivelTipoUsuario::BIBLIOTECA,
]);

test('permite aos demais níveis alterar município estrangeiro', function (int $accessLevel) {
    $rule = new CityRestrictOperationRule($accessLevel);

    expect($rule->passes('city', $this->foreignCity))->toBeTrue();
})->with([
    'institucional' => App_Model_NivelTipoUsuario::INSTITUCIONAL,
    'escola' => App_Model_NivelTipoUsuario::ESCOLA,
    'biblioteca' => App_Model_NivelTipoUsuario::BIBLIOTECA,
]);

test('explica que municípios brasileiros já vêm cadastrados', function () {
    $rule = new CityRestrictOperationRule(App_Model_NivelTipoUsuario::INSTITUCIONAL);

    expect($rule->message())->toBe('Não é permitido edição de municípios brasileiros, pois já estão previamente cadastrados.');
});

test('continua bloqueando o município brasileiro movido para um estado estrangeiro', function () {
    $this->brazilianCity->state_id = $this->foreignState->getKey();

    $rule = new CityRestrictOperationRule(App_Model_NivelTipoUsuario::INSTITUCIONAL);

    expect($rule->passes('city', $this->brazilianCity))->toBeFalse();
});

test('usa o estado informado no cadastro de um município novo', function () {
    $rule = new CityRestrictOperationRule(App_Model_NivelTipoUsuario::INSTITUCIONAL);

    expect($rule->passes('city', CityFactory::new()->makeOne(['state_id' => $this->brazilianState])))->toBeFalse()
        ->and($rule->passes('city', CityFactory::new()->makeOne(['state_id' => $this->foreignState])))->toBeTrue();
});
