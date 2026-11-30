<?php

use App\Models\LegacyIndividual;
use Database\Factories\LegacyIndividualFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Api\DiarioApiRequestTestTrait;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, DiarioApiRequestTestTrait::class);

beforeEach(function () {
    $this->individual = LegacyIndividualFactory::new()->create(['nome_social' => 'Nome Antigo']);

    $this->pessoaRequest = function (array $params): array {
        return array_merge([
            'oper' => 'post',
            'resource' => 'pessoa',
            'pessoa_id' => $this->individual->getKey(),
            'nome' => $this->individual->person->name,
            'sexo' => 'F',
            'datanasc' => '10/05/2010',
        ], $params);
    };
});

test('altera o nome social pelo modal de editar pessoa do aluno', function () {
    $response = $this->postResource('/module/Api/Pessoa', ($this->pessoaRequest)(['nome_social' => 'Nome Novo']));

    $response->assertOk()->assertJsonPath('pessoa_id', (string) $this->individual->getKey());
    expect($this->individual->refresh()->nome_social)->toBe('Nome Novo');
});

test('apaga o nome social quando o campo é enviado vazio', function () {
    $response = $this->postResource('/module/Api/Pessoa', ($this->pessoaRequest)(['nome_social' => '']));

    $response->assertOk()->assertJsonPath('pessoa_id', (string) $this->individual->getKey());
    expect($this->individual->refresh()->nome_social)->toBeNull();
});

test('mantém o nome social quando o campo não é enviado, como no modal de pai e mãe', function () {
    $response = $this->postResource('/module/Api/Pessoa', ($this->pessoaRequest)([]));

    $response->assertOk()->assertJsonPath('pessoa_id', (string) $this->individual->getKey());
    expect(LegacyIndividual::find($this->individual->getKey())->nome_social)->toBe('Nome Antigo');
});
