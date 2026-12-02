<?php

use App\Models\LegacyEnrollment;
use App\Models\LegacyRegistration;
use Database\Factories\LegacyTransferRequestFactory;
use Database\Factories\LegacyUserFactory;
use Illuminate\Support\Facades\DB;
use Tests\Request\Support\EnrollmentScenario;
use Tests\Request\Support\LegacyFields;

/**
 * O formulário de matrícula no modo "copiar enturmações": recebe uma turma de
 * origem e matricula e enturma os alunos dela em uma turma de destino.
 */
beforeEach(function () {
    $this->user = LegacyUserFactory::new()->admin()->create();
    $this->actingAs($this->user);

    $this->scenario = EnrollmentScenario::for($this->user, 2030);
    $this->institution = $this->user->institution;

    // A factory põe o fechamento e a data-base no dia de hoje; sem isto as
    // regras de data dependeriam do dia em que a suíte roda.
    $this->institution->update(['data_fechamento' => null, 'data_base_matricula' => null]);

    $this->source = $this->scenario->schoolClass(['nm_turma' => 'Turma Origem']);
    $this->target = $this->scenario->schoolClass(['nm_turma' => 'Turma Destino', 'max_aluno' => 10]);

    $this->ana = $this->scenario->enrolled('Ana Alves', $this->source, ['sequencial' => 1]);
    $this->bruno = $this->scenario->enrolled('Bruno Barros', $this->source, ['sequencial' => 1]);

    $this->url = '/intranet/educar_matricula_cad.php?ref_cod_turma_copiar_enturmacoes=' . $this->source->getKey();

    $this->payload = fn (array $overrides = []) => LegacyFields::from($this->get($this->url)->assertOk()->getContent(), $overrides + [
        'ano' => 2030,
        'ref_cod_instituicao' => $this->scenario->institution,
        'ref_cod_escola' => $this->scenario->school->getKey(),
        'ref_cod_curso' => $this->scenario->course->getKey(),
        'ref_cod_serie' => $this->scenario->grade->getKey(),
        'ref_cod_turma' => $this->target->getKey(),
        'data_matricula' => '10/02/2030',
    ]);

    $this->enrolledInTarget = fn () => LegacyEnrollment::query()->where('ref_cod_turma', $this->target->getKey())->count();

    // Envia a cópia e confere que foi recusada com a mensagem, sem gravar matrícula nem enturmação.
    $this->refused = function (string $message, array $overrides = []) {
        $payload = ($this->payload)($overrides);
        $registrations = LegacyRegistration::query()->count();

        $this->post($this->url, $payload)->assertOk()->assertSee($message, false);

        expect(DB::transactionLevel())->toBe(1)
            ->and(($this->enrolledInTarget)())->toBe(0)
            ->and(LegacyRegistration::query()->count())->toBe($registrations);
    };

    // Envia a cópia e confere que os dois alunos foram enturmados na turma de destino.
    $this->accepted = function (array $overrides = []) {
        $this->post($this->url, ($this->payload)($overrides))
            ->assertRedirect(route('enrollments.batch.enroll.index', ['schoolClass' => $this->target->getKey()]));

        expect(($this->enrolledInTarget)())->toBe(2);
    };
});

test('abre no modo de copiar enturmações, sem aluno', function () {
    $response = $this->get($this->url)->assertOk()->assertSee('Gravar enturmações');
    $fields = LegacyFields::from($response->getContent());

    expect($fields['tipoacao'])->toBe('Enturmar')
        ->and($fields['ref_cod_turma_copiar_enturmacoes'])->toBe((string) $this->source->getKey())
        ->and($fields['ref_cod_aluno'])->toBe('');
});

test('matricula e enturma na turma de destino os alunos da turma de origem', function () {
    $this->post($this->url, ($this->payload)())
        ->assertRedirect(route('enrollments.batch.enroll.index', ['schoolClass' => $this->target->getKey()]));

    expect(($this->enrolledInTarget)())->toBe(2);

    $registration = LegacyRegistration::query()
        ->where('ref_cod_aluno', $this->ana->registration->ref_cod_aluno)
        ->whereKeyNot($this->ana->ref_cod_matricula)
        ->sole();

    expect($registration)
        ->ref_ref_cod_escola->toBe($this->scenario->school->getKey())
        ->ref_ref_cod_serie->toBe($this->scenario->grade->getKey())
        ->ref_cod_curso->toBe($this->scenario->course->getKey())
        ->ano->toBe(2030)
        ->aprovado->toBe(App_Model_MatriculaSituacao::EM_ANDAMENTO)
        ->ativo->toBe(1)
        ->ultima_matricula->toBe(1)
        ->ref_usuario_cad->toBe($this->user->getKey())
        ->and($registration->data_matricula->format('Y-m-d'))->toBe('2030-02-10');

    $enrollment = LegacyEnrollment::query()->where('ref_cod_matricula', $registration->getKey())->sole();

    expect($enrollment)
        ->ref_cod_turma->toBe($this->target->getKey())
        ->sequencial->toBe(1)
        ->ativo->toBe(1)
        ->and($enrollment->data_enturmacao->format('Y-m-d'))->toBe('2030-02-10');
});

test('recusa a cópia sem uma data da matrícula válida, sem gravar nada', function (string $date, string $message) {
    ($this->refused)($message, ['data_matricula' => $date]);
})->with([
    'vazia' => ['', 'O campo Data da Matrícula é obrigatório.'],
    'só espaços' => ['   ', 'O campo Data da Matrícula é obrigatório.'],
    'texto' => ['abc', 'Informe uma data da matrícula válida.'],
    'dia inexistente' => ['31/02/2030', 'Informe uma data da matrícula válida.'],
    'formato do banco' => ['2030-02-10', 'Informe uma data da matrícula válida.'],
    'com SQL' => ["10/02/2030'); --", 'Informe uma data da matrícula válida.'],
]);

// As mesmas regras de data da nova matrícula valem para a cópia.
test('recusa a data anterior ao início do ano letivo, a não ser que a instituição permita', function () {
    ($this->refused)(
        'A data de matrícula precisa ser igual ou maior que a data de início do ano letivo da escola ou turma (01/02/2030).',
        ['data_matricula' => '15/01/2030']
    );

    $this->institution->update(['permitir_matricula_fora_periodo_letivo' => true]);

    ($this->accepted)(['data_matricula' => '15/01/2030']);
});

test('recusa a data posterior ao fim do ano letivo', function (string $date) {
    ($this->refused)(
        'A data de matrícula precisa ser igual ou menor que a data fim do ano letivo da escola ou turma (15/12/2030).',
        ['data_matricula' => $date]
    );
})->with([
    'depois do fim' => '20/12/2030',
    'no ano seguinte' => '10/02/2031',
]);

test('recusa a data posterior à data de fechamento da instituição', function () {
    $this->institution->update(['data_fechamento' => '1990-06-30']);

    ($this->refused)('Não é possível matricular alunos após a data de fechamento.', ['data_matricula' => '01/08/2030']);
    ($this->accepted)(['data_matricula' => '30/06/2030']);
});

test('recusa toda a cópia quando a data é anterior à saída por transferência de um dos alunos', function () {
    $transferred = $this->scenario->registration([
        'ref_cod_aluno' => $this->bruno->registration->ref_cod_aluno,
        'aprovado' => App_Model_MatriculaSituacao::TRANSFERIDO,
        'data_cancel' => '2030-03-10',
        'ref_ref_cod_serie' => $this->scenario->grade('Segundo Ano'),
    ]);

    LegacyTransferRequestFactory::new()->create(['ref_cod_matricula_saida' => $transferred, 'ref_cod_matricula_entrada' => null]);

    ($this->refused)(
        'O mesmo possui enturmação com data de saída anterior à data informada. Favor alterar a data de matrícula para ser superior a 10/03/2030.',
        ['data_matricula' => '05/03/2030']
    );
    ($this->accepted)(['data_matricula' => '11/03/2030']);
});

test('recusa quando a turma de destino não tem vagas para todos', function () {
    $this->target->update(['max_aluno' => 1]);

    $this->post($this->url, ($this->payload)())->assertOk()->assertSee('A turma não tem saldo de vagas suficiente.');

    expect(($this->enrolledInTarget)())->toBe(0);
});

test('recusa toda a cópia quando um aluno tem conflito de horário, sem gravar nada', function () {
    $this->institution->update(['obrigar_campos_censo' => true]);

    $schedule = [
        'tipo_mediacao_didatico_pedagogico' => 1,
        'nao_informar_educacenso' => 0,
        'hora_inicial' => '07:30:00',
        'hora_final' => '11:30:00',
        'dias_semana' => [2, 3, 4],
    ];

    $this->source->update($schedule);
    $this->target->update($schedule);

    ($this->refused)('O aluno já está matriculado em uma turma com esse horário.');

    // Uma nova tentativa continua recusada, sem criar duplicadas.
    ($this->refused)('O aluno já está matriculado em uma turma com esse horário.');
});
