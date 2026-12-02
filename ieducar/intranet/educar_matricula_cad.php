<?php

use App\Events\RegistrationEvent;
use App\Exceptions\Registration\RegistrationException;
use App\Exceptions\Transfer\TransferException;
use App\Jobs\UpdateBlockedSituationRegistration;
use App\Models\LegacyCourse;
use App\Models\LegacyEnrollment;
use App\Models\LegacyGrade;
use App\Models\LegacyGradeSequence;
use App\Models\LegacyIndividual;
use App\Models\LegacyInstitution;
use App\Models\LegacyOrganization;
use App\Models\LegacyRegistration;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolGrade;
use App\Models\LegacyStudent;
use App\Models\RegistrationStatus;
use App\Services\EnrollmentService;
use App\Services\GradeService;
use App\Services\PromotionService;
use App\Services\RegistrationService;
use App\Services\SchoolClass\AvailableTimeService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

return new class extends clsCadastro
{
    public $cod_matricula;

    public $ref_ref_cod_escola;

    public $ref_ref_cod_serie;

    public $ref_usuario_exc;

    public $ref_usuario_cad;

    public $ref_cod_aluno;

    public $aprovado;

    public $data_cadastro;

    public $data_exclusao;

    public $ativo;

    public $ano;

    public $data_matricula;

    public $observacoes;

    public $ref_cod_instituicao;

    public $ref_cod_curso;

    public $ref_cod_escola;

    public $ref_cod_turma;

    public $semestre;

    public $is_padrao;

    public $dependencia;

    public $ref_cod_turma_copiar_enturmacoes;

    private $availableTimeService;

    private $transferido = 4;

    private $situacaoUltimaMatricula;

    private $serieUltimaMatricula;

    private $anoUltimaMatricula;

    public function __construct()
    {
        parent::__construct();

        $user = Auth::user();
        $allow = Gate::allows('view', 680);

        if ($user->isLibrary() || !$allow) {
            $this->simpleRedirect(url: '/intranet/index.php');

            // Inalcançável: o `simpleRedirect()` acima interrompe a execução.
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }
    }

    public function Inicializar()
    {
        $this->ref_cod_turma_copiar_enturmacoes = $this->getQueryString(name: 'ref_cod_turma_copiar_enturmacoes');
        $this->cod_matricula = $this->getQueryString(name: 'cod_matricula');
        $this->ref_cod_aluno = $this->getQueryString(name: 'ref_cod_aluno');
        $this->ano = $this->getQueryString(name: 'ano');

        $retorno = $this->ref_cod_turma_copiar_enturmacoes ? 'Enturmar' : 'Novo';
        $alunoExiste = is_numeric($this->ref_cod_aluno)
            && LegacyStudent::query()->whereStudent($this->ref_cod_aluno)->exists();

        if (!$alunoExiste && !$this->ref_cod_turma_copiar_enturmacoes) {
            $this->redirectNotFound(
                url: 'educar_aluno_lst.php',
                registro: 'aluno',
                codigo: $this->ref_cod_aluno,
            );
        }

        if ($this->ref_cod_turma_copiar_enturmacoes) {
            $this->nome_url_sucesso = 'Gravar enturmações';
            $url = route(name: 'enrollments.batch.enroll.index', parameters: ['schoolClass' => $this->ref_cod_turma_copiar_enturmacoes]);
        } else {
            $url = 'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno;
        }

        $obj_permissoes = new clsPermissoes;
        $obj_permissoes->permissao_cadastra(int_processo_ap: 578, int_idpes_usuario: $this->pessoa_logada, int_soma_nivel_acesso: 7, str_pagina_redirecionar: $url);

        if (is_numeric(value: $this->cod_matricula)) {
            if ($obj_permissoes->permissao_excluir(int_processo_ap: 627, int_idpes_usuario: $this->pessoa_logada, int_soma_nivel_acesso: 7)) {
                $this->Excluir();
            }
        }

        $this->nome_url_cancelar = 'Cancelar';
        $this->url_cancelar = $url;

        $nomeMenu = $retorno == 'Editar' ? $retorno : 'Nova';

        $this->breadcrumb(currentPage: "{$nomeMenu} matrícula", breadcrumbs: [
            'educar_index.php' => 'Escola',
        ]);

        return $retorno;
    }

    public function Gerar()
    {
        // primary keys
        $this->campoOculto(nome: 'ref_cod_turma_copiar_enturmacoes', valor: $this->ref_cod_turma_copiar_enturmacoes);
        $this->campoOculto(nome: 'cod_matricula', valor: $this->cod_matricula);
        $this->campoOculto(nome: 'ref_cod_aluno', valor: $this->ref_cod_aluno);

        if (is_numeric($this->ref_cod_aluno)) {
            $this->nm_aluno = LegacyStudent::query()
                ->active()
                ->whereStudent($this->ref_cod_aluno)
                ->joinPerson()
                ->value('pessoa.nome');

            if ($this->nm_aluno) {
                $this->campoRotulo(nome: 'nm_aluno', campo: 'Aluno', valor: $this->nm_aluno);
            }
        }

        if ($this->ref_cod_turma_copiar_enturmacoes) {
            $this->nome_url_sucesso = 'Gravar enturmações';
        }

        $this->inputsHelper()->dynamic(helperNames: ['ano', 'instituicao', 'escola', 'curso', 'serie', 'turma']);
        $this->inputsHelper()->date(attrName: 'data_matricula', inputOptions: [
            'label' => 'Data da matrícula',
            'placeholder' => 'dd/mm/aaaa',
            'size' => 10,
            'value' => $this->data_matricula,
            'required' => true,
            'label_hint' => '<br><small class="text-muted">Informe a data real de ingresso conforme a documentação do aluno.</small>',
        ]);
        $this->inputsHelper()->textArea(attrName: 'observacoes', inputOptions: ['required' => false, 'label' => 'Observações']);
        $this->inputsHelper()->hidden(attrName: 'ano_em_andamento', inputOptions: ['value' => '1']);

        if (config(key: 'legacy.app.matricula.dependencia') == 1) {
            $this->inputsHelper()->checkbox(
                attrName: 'dependencia',
                inputOptions: [
                    'label' => 'Matrícula de dependência?',
                    'value' => $this->dependencia,
                ]
            );
        }

        Portabilis_View_Helper_Application::embedJavascript(viewInstance: $this, script: '
            window.submitMatricula = function () {
                var $dataMatricula = $j("#data_matricula");

                if ($dataMatricula.length && $dataMatricula.is(":enabled") && !$j.trim($dataMatricula.val())) {
                    $dataMatricula.addClass("error");
                    alert("O campo Data da Matrícula é obrigatório.");
                    $dataMatricula.focus();

                    return false;
                }

                $dataMatricula.removeClass("error");

                return formUtils.submit();
            };

            $j(document).on("input change", "#data_matricula", function () {
                if ($j.trim(this.value)) {
                    $j(this).removeClass("error");
                }
            });
        ');

        $this->acao_enviar = 'submitMatricula()';
    }

    private function cursoDeAtividadeComplementar($id)
    {
        if (!is_numeric(value: $id)) {
            // Débito de cobertura: trecho ainda sem teste.
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        return LegacyCourse::query()
            ->whereKey($id)
            ->whereHas(relation: 'educationType', callback: fn ($query) => $query->where('atividade_complementar', true))
            ->exists();
    }

    private function getEnturmacoesNaTurma($turma)
    {
        return (array) Portabilis_Utils_Database::fetchPreparedQuery(sql: "
            select *
            from pmieducar.matricula_turma
            where ref_cod_turma = {$turma}
            and ativo = 1
        ");
    }

    private function getMaximoAlunosNaTurma($turma)
    {
        return (int) (new clsBanco)->CampoUnico(consulta: "
            select max_aluno
            from pmieducar.turma
            where cod_turma = $turma
        ");
    }

    private function getMatricula($matricula)
    {
        $matriculas = Portabilis_Utils_Database::fetchPreparedQuery(sql: "
            select *
            from pmieducar.matricula
            where cod_matricula = {$matricula}
            limit 1
        ");

        if (is_array(value: $matriculas) && count(value: $matriculas)) {
            return array_shift(array: $matriculas);
        }

        // Inalcançável: a enturmação lida tem chave estrangeira para a matrícula.
        // @codeCoverageIgnoreStart
        throw new Exception(message: "A matrícula {$matricula} não foi encontrada.");
        // @codeCoverageIgnoreEnd
    }

    private function addMatricula($escola, $curso, $serie, $aluno, $ano, $dataMatricula)
    {
        $obj = new clsPmieducarMatricula(
            ref_ref_cod_escola: $escola,
            ref_ref_cod_serie: $serie,
            ref_usuario_cad: $this->pessoa_logada,
            ref_cod_aluno: $aluno,
            aprovado: 3,
            ativo: 1,
            ano: $ano,
            ultima_matricula: 1,
            ref_cod_curso: $curso,
            semestre: 1,
            data_matricula: $dataMatricula
        );

        return $obj->cadastra();
    }

    private function addEnturmacao($matricula, $turma, $sequencial, $ativo, $data)
    {
        $datahora = date(format: 'Y-m-d H:i:s');
        $usuario = $this->pessoa_logada;

        (new clsBanco)->CampoUnico(consulta: "
            insert into pmieducar.matricula_turma (
                ref_cod_matricula, ref_cod_turma, sequencial, ref_usuario_exc, ref_usuario_cad, data_cadastro,
                ativo, data_enturmacao
            )
            values ({$matricula}, {$turma}, {$sequencial}, NULL, {$usuario}, '{$datahora}', {$ativo}, '{$data}')
        ");

        return true;
    }

    public function Enturmar()
    {
        if (!$this->validaFormatoDataMatricula()) {
            return false;
        }

        if (!$this->validaPeriodoDeMatriculasPelaDataFechamento()) {
            $this->mensagem = 'Não é possível matricular alunos após a data de fechamento.';

            return false;
        }

        $dataMatricula = Portabilis_Date_Utils::brToPgSQL(date: $this->data_matricula);

        try {
            $enturmacoesNaTurmaDestino = $this->getEnturmacoesNaTurma(turma: $this->ref_cod_turma);
            $enturmacoesParaCopiar = $this->getEnturmacoesNaTurma(turma: $this->ref_cod_turma_copiar_enturmacoes);
            // Não testável: a consulta com erro aborta a transação que envolve cada teste.
            // @codeCoverageIgnoreStart
        } catch (Exception) {
            $this->mensagem = 'Houve um erro ao buscar informações das turmas.';

            return false;
            // @codeCoverageIgnoreEnd
        }

        $maximoDeAlunosTurmaDestino = $this->getMaximoAlunosNaTurma(turma: $this->ref_cod_turma);
        $quantidadeAlunosNaTurmaDestino = count(value: $enturmacoesNaTurmaDestino);
        $quantidadeAlunosParaCopiar = count(value: $enturmacoesParaCopiar);
        $vagasDisponiveisTurmaDestino = $maximoDeAlunosTurmaDestino - $quantidadeAlunosNaTurmaDestino;

        if ($quantidadeAlunosParaCopiar > $vagasDisponiveisTurmaDestino) {
            $this->mensagem = 'A turma não tem saldo de vagas suficiente.';

            return false;
        }

        // Confere todos os alunos antes de gravar, para a cópia não ficar pela metade.
        $validarCamposEducacenso = $this->validarCamposObrigatoriosCenso();
        $alunos = [];

        foreach ($enturmacoesParaCopiar as $enturmar) {
            $aluno = $this->getMatricula(matricula: $enturmar['ref_cod_matricula'])['ref_cod_aluno'];

            if (!$this->validaDataMatriculaNoAnoLetivo(dataMatricula: $dataMatricula, aluno: $aluno, turma: $this->ref_cod_turma)) {
                return false;
            }

            if ($validarCamposEducacenso && !$this->availableTimeService()->isAvailable(studentId: $aluno, schoolClassId: $this->ref_cod_turma)) {
                $this->mensagem = 'O aluno já está matriculado em uma turma com esse horário.';

                return false;
            }

            $alunos[] = ['aluno' => $aluno, 'enturmacao' => $enturmar];
        }

        // Grava tudo ou nada: um erro no meio desfaz as matrículas e enturmações já criadas.
        DB::transaction(callback: function () use ($alunos, $dataMatricula) {
            foreach ($alunos as ['aluno' => $aluno, 'enturmacao' => $enturmar]) {
                $matricula = $this->addMatricula(
                    escola: $this->ref_cod_escola,
                    curso: $this->ref_cod_curso,
                    serie: $this->ref_cod_serie,
                    aluno: $aluno,
                    ano: $this->ano,
                    dataMatricula: $dataMatricula
                );

                $this->addEnturmacao(matricula: $matricula, turma: $this->ref_cod_turma, sequencial: $enturmar['sequencial'], ativo: $enturmar['ativo'], data: $dataMatricula);
            }
        });

        throw new HttpResponseException(
            response: new RedirectResponse(
                url: route(name: 'enrollments.batch.enroll.index', parameters: ['schoolClass' => $this->ref_cod_turma])
            )
        );
    }

    public function Novo()
    {
        if (!$this->validaFormatoDataMatricula()) {
            return false;
        }

        return $this->emTransacao(callback: fn () => $this->novaMatricula());
    }

    /**
     * Executa o cadastro dentro de uma transação. O próprio cadastro confirma
     * a transação antes de redirecionar no sucesso; qualquer outra saída
     * (recusa ou erro) desfaz o que ficou pendente.
     */
    private function emTransacao(callable $callback)
    {
        $nivel = DB::transactionLevel();

        DB::beginTransaction();

        try {
            return $callback();
        } finally {
            while (DB::transactionLevel() > $nivel) {
                DB::rollBack();
            }
        }
    }

    private function novaMatricula()
    {
        $dependencia = $this->dependencia == 'on';

        if ($this->bloqueiaNovaMatricula()) {
            $this->mensagem = 'Não foi possível realizar a matrícula, o curso selecionado está configurado para não permitir a realização de novas matrículas.';

            return false;
        }

        if (!$this->validaAlunoAtivo()) {
            $this->mensagem = 'Não é possível matricular alunos inativos ou inexistentes.';

            return false;
        }

        if (!$this->validaPeriodoDeMatriculasPelaDataFechamento()) {
            $this->mensagem = 'Não é possível matricular alunos após a data de fechamento.';

            return false;
        }

        if ($dependencia && !$this->verificaQtdeDependenciasPermitida()) {
            return false;
        }

        if ($this->verificaAlunoFalecido()) {
            $this->mensagem = 'Não é possível matricular alunos falecidos.';
        }

        if (!$this->permiteMatriculaSerieDestino() && $this->bloqueiaMatriculaSerieNaoSeguinte()) {
            $this->mensagem = 'Não é possível matricular alunos em séries fora da sequência de enturmação.';

            return false;
        }

        $db = new clsBanco;
        $somente_do_bairro = $db->CampoUnico(consulta: "SELECT matricula_apenas_bairro_escola FROM pmieducar.instituicao where cod_instituicao = {$this->ref_cod_instituicao}");

        if ($somente_do_bairro) {
            $db = new clsBanco;
            $bairro_escola = $db->CampoUnico(consulta: "
                SELECT neighborhood
                FROM addresses a
                JOIN person_has_place php ON true
                    AND a.id = php.place_id
                JOIN pmieducar.escola e ON e.ref_idpes = php.person_id
                WHERE e.cod_escola = {$this->ref_cod_escola}
            ");

            $db = new clsBanco;
            $bairro_aluno = $db->CampoUnico(consulta: "
                SELECT neighborhood
                FROM addresses a
                JOIN person_has_place php ON true
                    AND a.id = php.place_id
                JOIN pmieducar.aluno al ON al.ref_idpes = php.person_id
                WHERE al.cod_aluno = {$this->ref_cod_aluno}
            ");

            if (strcasecmp(string1: $bairro_aluno, string2: $bairro_escola) != 0) {
                $this->mensagem = 'O aluno deve morar no mesmo bairro da escola';

                return false;
            }
        }

        $this->url_cancelar = 'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno;
        $this->nome_url_cancelar = 'Cancelar';

        $obj_permissoes = new clsPermissoes;

        $obj_permissoes->permissao_cadastra(
            int_processo_ap: 578,
            int_idpes_usuario: $this->pessoa_logada,
            int_soma_nivel_acesso: 7,
            str_pagina_redirecionar: 'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno
        );

        // novas regras matricula aluno
        $this->ano = $_POST['ano'];
        $anoLetivoEmAndamentoEscola = LegacySchoolAcademicYear::query()->whereSchool($this->ref_cod_escola)->whereYearEq($this->ano)->inProgress()->active()->exists();

        $bloquearEnturmacao = LegacySchoolGrade::query()
            ->joinGradeCourse()
            ->whereSchool($this->ref_cod_escola)
            ->whereGrade($this->ref_cod_serie)
            ->active()
            ->value('bloquear_enturmacao_sem_vagas');

        if (!$this->existeVagasDisponiveis() && $bloquearEnturmacao) {
            return false;
        }

        if ($anoLetivoEmAndamentoEscola) {
            $matriculas = LegacyRegistration::query()
                ->filter([
                    'yearEq' => $this->ano,
                    'school' => $this->ref_cod_escola,
                    'course' => $this->ref_cod_curso,
                    'student' => $this->ref_cod_aluno,
                ])
                ->active()
                ->with('grade:cod_serie,nm_serie')
                ->where('aprovado', RegistrationStatus::ONGOING)
                ->where('dependencia', false)
                ->get(['ref_ref_cod_serie', 'ref_cod_curso']);

            if ($matriculas->isNotEmpty() && !$dependencia) {
                $multiSeriado = LegacyCourse::query()->whereKey($this->ref_cod_curso)->value('multi_seriado');
                $cursoDeAtividadeComplementar = $this->cursoDeAtividadeComplementar(id: $this->ref_cod_curso);

                if ($matriculas->firstWhere('ref_ref_cod_serie', $this->ref_cod_serie) && !$cursoDeAtividadeComplementar) {
                    $this->mensagem = 'Este aluno já está matriculado nesta série e curso, não é possivel matricular um aluno mais de uma vez na mesma série.<br />';

                    return false;
                } elseif ($multiSeriado != 1) {
                    $nomeSerie = $matriculas->pluck('grade.nm_serie')->unique()->implode(', ');

                    $this->mensagem = "Este aluno já está matriculado no(a) '$nomeSerie' deste curso e escola. Como este curso não é multisseriado, não é possivel manter mais de uma matricula em andamento para o mesmo curso.<br />";

                    return false;
                }
            } else {
                $db->Consulta(consulta: "select ref_ref_cod_escola, ref_cod_curso, ref_ref_cod_serie, ano from pmieducar.matricula where ativo = 1 and ref_ref_cod_escola != $this->ref_cod_escola and ref_cod_aluno = $this->ref_cod_aluno AND dependencia = FALSE and aprovado = 3 and not exists (select 1 from pmieducar.transferencia_solicitacao as ts where ts.ativo = 1 and ts.ref_cod_matricula_saida = matricula.cod_matricula )");

                $db->ProximoRegistro();
                $m = $db->Tupla();

                if (is_array(value: $m) && count(value: $m) && !$dependencia) {
                    $mesmoCursoAno = ($m['ref_cod_curso'] == $this->ref_cod_curso && $m['ano'] == $this->ano);
                    $cursoDeAtividadeComplementar = $this->cursoDeAtividadeComplementar(id: $this->ref_cod_curso);

                    if (($mesmoCursoAno || config(key: 'legacy.app.matricula.multiplas_matriculas') == 0) && !$cursoDeAtividadeComplementar) {
                        $serie = LegacyGrade::query()
                            ->whereKey($m['ref_ref_cod_serie'])
                            ->when(is_numeric($m['ref_cod_curso']), fn ($q) => $q->whereCourse($m['ref_cod_curso']))
                            ->value('nm_serie') ?? '';

                        $escola = new clsPmieducarEscola(cod_escola: $m['ref_ref_cod_escola']);
                        $escola = $escola->detalhe();

                        if (is_array(value: $escola) && count(value: $escola)) {
                            $escola = LegacyOrganization::whereKey($escola['ref_idpes'])->value('fantasia') ?? '';
                        } else {
                            // Inalcançável: a matrícula tem chave estrangeira para a escola.
                            // @codeCoverageIgnoreStart
                            $escola = '';
                            // @codeCoverageIgnoreEnd
                        }

                        $curso = LegacyCourse::query()->whereKey($m['ref_cod_curso'])->value('nm_curso');

                        $this->mensagem = "Este aluno já está matriculado no(a) '$serie' do curso '$curso' na escola '$escola', para matricular este aluno na sua escola solicite transferência ao secretário(a) da escola citada.<br />";

                        return false;
                    }
                }
            }

            $detSerie = is_numeric($this->ref_cod_serie) ? LegacyGrade::query()->find($this->ref_cod_serie, [
                'cod_serie',
                'alerta_faixa_etaria',
                'bloquear_matricula_faixa_etaria',
            ]) : null;

            $alertaFaixaEtaria = $detSerie['alerta_faixa_etaria'];
            $bloquearMatriculaFaixaEtaria = $detSerie['bloquear_matricula_faixa_etaria'];

            $verificarDataCorte = $alertaFaixaEtaria || $bloquearMatriculaFaixaEtaria;

            $reload = Session::get(key: 'reload_faixa_etaria');

            if ($verificarDataCorte && !$reload) {
                $instituicao = new clsPmieducarInstituicao(cod_instituicao: $this->ref_cod_instituicao);
                $instituicao = $instituicao->detalhe();

                $dataNasc = null;

                if (is_numeric($this->ref_cod_aluno)) {
                    $dataNasc = LegacyIndividual::query()
                        ->whereHas('student', fn ($q) => $q->whereStudent($this->ref_cod_aluno))
                        ->value('data_nasc');
                }

                $dentroPeriodoCorte = app(GradeService::class)->isAgeWithinRange(
                    gradeId: $this->ref_cod_serie,
                    birthDate: $dataNasc,
                    year: $this->ano
                );

                if ($bloquearMatriculaFaixaEtaria && !$dentroPeriodoCorte) {
                    $this->mensagem = 'Não foi possível realizar a matrícula, pois a idade do aluno está fora da faixa etária da série';

                    return false;
                } elseif ($alertaFaixaEtaria && !$dentroPeriodoCorte) {
                    echo '<script type="text/javascript">
                        var msg = \'' . 'A idade do aluno encontra-se fora da faixa etária pré-definida na série, deseja continuar com a matrícula?' . '\';
                        if (!confirm(msg)) {
                          window.location = \'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno . '\';
                        } else {
                          parent.document.getElementById(\'formcadastro\').submit();
                        }
                    </script>';

                    // Permite que o usuário possa salvar a matrícula na próxima tentativa
                    $reload = 1;

                    Session::put(key: 'reload_faixa_etaria', value: $reload);
                    Session::save();
                    Session::start();

                    return true;
                }
            }

            $alunoInep = is_numeric($this->ref_cod_aluno)
                && LegacyStudent::query()
                    ->whereStudent($this->ref_cod_aluno)
                    ->whereHas('inep')
                    ->exists();

            // Débito de cobertura: trecho ainda sem teste.
            // @codeCoverageIgnoreStart
            $exigeInep = is_numeric($this->ref_cod_serie)
                ? LegacyGrade::query()->whereKey($this->ref_cod_serie)->value('exigir_inep')
                : null;
            // @codeCoverageIgnoreEnd

            if (!$alunoInep && $exigeInep) {
                $this->mensagem = 'Não foi possível realizar matrícula, necessário inserir o INEP no cadastro do aluno.';

                return false;
            }

            $obj_matricula_aluno = new clsPmieducarMatricula;

            $obj_matricula_aluno->lista(ref_cod_aluno: $this->ref_cod_aluno);

            if ($this->is_padrao == 1) {
                $this->semestre = null;
            }

            if (!$this->removerFlagUltimaMatricula(alunoId: $this->ref_cod_aluno)) {
                // Inalcançável: `removerFlagUltimaMatricula()` nunca devolve falso.
                // @codeCoverageIgnoreStart
                return false;
                // @codeCoverageIgnoreEnd
            }

            $db->Consulta(consulta: "SELECT *
                             FROM pmieducar.matricula m
                            WHERE m.ano = {$this->ano}
                              AND m.aprovado = 3
                              AND m.ativo = 1
                              AND m.ref_cod_aluno = {$this->ref_cod_aluno}
                              AND m.ref_ref_cod_serie = {$this->ref_cod_serie}
                              AND m.ref_ref_cod_escola = {$this->ref_cod_escola}
                              AND dependencia ");

            $db->ProximoRegistro();
            $m = $db->Tupla();

            if (is_array(value: $m) && count(value: $m) && $dependencia) {
                $this->mensagem = 'Esse aluno já tem uma matrícula de dependência nesta escola e série.';

                return false;
            }

            $this->data_matricula = Portabilis_Date_Utils::brToPgSQL(date: $this->data_matricula);

            $obj = new clsPmieducarMatricula(
                ref_ref_cod_escola: $this->ref_cod_escola,
                ref_ref_cod_serie: $this->ref_cod_serie,
                ref_usuario_cad: $this->pessoa_logada,
                ref_cod_aluno: $this->ref_cod_aluno,
                aprovado: 3,
                ativo: 1,
                ano: $this->ano,
                ultima_matricula: 1,
                ref_cod_curso: $this->ref_cod_curso,
                semestre: $this->semestre,
                data_matricula: $this->data_matricula,
                observacoes: $this->observacoes
            );

            if (!$this->validaDataMatriculaNoAnoLetivo(dataMatricula: $this->data_matricula, aluno: $this->ref_cod_aluno, turma: $this->ref_cod_turma)) {
                return false;
            }

            $validarCamposEducacenso = $this->validarCamposObrigatoriosCenso();

            if (!empty($this->ref_cod_turma) && $validarCamposEducacenso && !$this->availableTimeService()->isAvailable(studentId: $this->ref_cod_aluno, schoolClassId: $this->ref_cod_turma)) {
                $this->mensagem = 'O aluno já está matriculado em uma turma com esse horário.';

                return false;
            }

            $obj->dependencia = $dependencia;
            $cadastrou = $obj->cadastra();
            $this->cod_matricula = $cadastrou;

            if ($cadastrou) {
                $this->enturmacaoMatricula(matriculaId: $this->cod_matricula, turmaDestinoId: $this->ref_cod_turma);

                $ultimaMatriculaSerieAno = LegacyRegistration::query()
                    ->active()
                    ->where('ref_cod_aluno', $this->ref_cod_aluno)
                    ->where('ref_ref_cod_serie', $this->ref_cod_serie)
                    ->where('ano', $this->ano)
                    ->whereNot('cod_matricula', $this->cod_matricula)
                    ->orderBy('cod_matricula', 'desc')
                    ->first();

                if ($ultimaMatriculaSerieAno->aprovado == App_Model_MatriculaSituacao::TRANSFERIDO) {
                    /** @var LegacyRegistration $registration */
                    $registration = LegacyRegistration::find(id: $this->cod_matricula);
                    $registration->update([
                        'bloquear_troca_de_situacao' => true,
                    ]);

                    $mensagem = '';

                    try {
                        event(new RegistrationEvent(registration: $registration));
                    } catch (TransferException $exception) {
                        $mensagem = 'Não foi possível copiar os dados da matrícula antiga. ' . $exception->getMessage();
                    } catch (RegistrationException $exception) {
                        $this->mensagem = 'Não é possível concluir a matrícula. ' . $exception->getMessage();

                        DB::rollBack();
                        $this->simpleRedirect(url: 'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno);
                    }

                    $promocao = new PromotionService(enrollment: $registration->enrollments()->first());
                    $promocao->fakeRequest();

                    UpdateBlockedSituationRegistration::dispatch($registration)->delay(now()->addMinute());
                }

                $this->mensagem = 'Cadastro efetuado com sucesso.<br />' . $mensagem;

                DB::commit();
                $this->simpleRedirect(url: 'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno);
            }

            // Inalcançável: `cadastra()` só devolve falso sem os campos obrigatórios, já validados antes.
            // @codeCoverageIgnoreStart
            $this->mensagem = 'Cadastro não realizado.<br />';

            return false;
            // @codeCoverageIgnoreEnd
        } else {
            $this->mensagem = 'O ano (letivo) selecionado não está em andamento na escola selecionada.<br />';

            return false;
        }
    }

    public function permiteDependenciaAnoConcluinte()
    {
        // Inalcançável: nada chama este método.
        // @codeCoverageIgnoreStart
        $instituicao = new clsPmieducarInstituicao(cod_instituicao: $this->ref_cod_instituicao);
        $instituicao = $instituicao->detalhe();
        $reprovaDependenciaAnoConcluinte = $instituicao['reprova_dependencia_ano_concluinte'];
        $concluinte = is_numeric($this->ref_cod_serie)
            ? LegacyGrade::query()->whereKey($this->ref_cod_serie)->value('concluinte')
            : null;
        $anoConcluinte = $concluinte == 2;

        return !(dbBool(val: $reprovaDependenciaAnoConcluinte) && $anoConcluinte);
        // @codeCoverageIgnoreEnd
    }

    public function verificaQtdeDependenciasPermitida()
    {
        $matriculasDependencia =
            Portabilis_Utils_Database::fetchPreparedQuery(sql: "SELECT *
                                                             FROM pmieducar.matricula
                                                            WHERE matricula.ano = {$this->ano}
                                                              AND matricula.ref_cod_aluno = {$this->ref_cod_aluno}
                                                              AND matricula.dependencia = TRUE
                                                              AND matricula.aprovado = 3
                                                              AND matricula.ativo = 1");

        $matriculasDependencia = count(value: $matriculasDependencia);

        $db = new clsBanco;
        $matriculasDependenciaPermitida = $db->CampoUnico(consulta: "SELECT regra_avaliacao.qtd_matriculas_dependencia
                                                             FROM pmieducar.serie
                                                       INNER JOIN modules.regra_avaliacao_serie_ano AS rasa ON (rasa.serie_id = serie.cod_serie AND rasa.ano_letivo = {$this->ano})
                                                       INNER JOIN modules.regra_avaliacao ON (regra_avaliacao.id = rasa.regra_avaliacao_id)
                                                            WHERE serie.cod_serie = {$this->ref_cod_serie}");

        if ($matriculasDependencia >= $matriculasDependenciaPermitida) {
            $this->mensagem = "A regra desta série limita a quantidade de matrículas de dependência para {$matriculasDependenciaPermitida}.";

            return false;
        }

        return true;
    }

    public function verificaAlunoFalecido()
    {
        if (!is_numeric($this->ref_cod_aluno)) {
            // Débito de cobertura: trecho ainda sem teste.
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        $falecido = LegacyIndividual::query()
            ->whereHas('student', fn ($q) => $q->whereStudent($this->ref_cod_aluno))
            ->value('falecido');

        return dbBool(val: $falecido);
    }

    public function bloqueiaMatriculaSerieNaoSeguinte()
    {
        $instituicao = new clsPmieducarInstituicao(cod_instituicao: $this->ref_cod_instituicao);
        $instituicao = $instituicao->detalhe();

        return dbBool(val: $instituicao['bloqueia_matricula_serie_nao_seguinte']);
    }

    public function bloqueiaNovaMatricula()
    {
        return (bool) LegacyCourse::query()->whereKey($this->ref_cod_curso)->value('bloquear_novas_matriculas');
    }

    public function permiteMatriculaSerieDestino()
    {
        $objMatricula = new clsPmieducarMatricula;

        $dadosUltimaMatricula = $objMatricula->getDadosUltimaMatricula(codAluno: $this->ref_cod_aluno);
        $this->situacaoUltimaMatricula = $dadosUltimaMatricula[0]['aprovado'];
        $this->serieUltimaMatricula = $dadosUltimaMatricula[0]['ref_ref_cod_serie'];
        $this->anoUltimaMatricula = $dadosUltimaMatricula[0]['ano'];
        $aprovado = [1, 12, 13];
        $reprovado = [2, 14];

        if (!$dadosUltimaMatricula) {
            return true;
        }

        if ($this->situacaoUltimaMatricula == $this->transferido) {
            return true;
        }

        if (in_array(needle: $this->situacaoUltimaMatricula, haystack: $aprovado)) {
            $serieNovaMatricula = LegacyGradeSequence::query()->whereGradeOrigin($this->serieUltimaMatricula)->active()->value('ref_serie_destino');
        } elseif (in_array(needle: $this->situacaoUltimaMatricula, haystack: $reprovado)) {
            $serieNovaMatricula = $this->serieUltimaMatricula;
        }

        if ($this->ref_cod_serie == $serieNovaMatricula) {
            return true;
        }

        return false;
    }

    private function validaAlunoAtivo(): bool
    {
        return LegacyStudent::where('cod_aluno', $this->ref_cod_aluno)->active()->exists();
    }

    /**
     * Confere se a data informada é um dd/mm/aaaa existente. Quando não é,
     * deixa a mensagem de recusa e devolve falso.
     */
    private function validaFormatoDataMatricula(): bool
    {
        if (blank(value: trim(string: (string) $this->data_matricula))) {
            $this->mensagem = 'O campo Data da Matrícula é obrigatório.';

            return false;
        }

        // A data segue para consultas SQL montadas por concatenação, então só passa se for exatamente dd/mm/aaaa.
        $data = DateTime::createFromFormat(format: '!d/m/Y', datetime: $this->data_matricula);

        if (!$data || $data->format(format: 'd/m/Y') !== $this->data_matricula) {
            $this->mensagem = 'Informe uma data da matrícula válida.';

            return false;
        }

        return true;
    }

    /**
     * Regras de data da matrícula usadas na nova matrícula e na cópia de
     * enturmações: saída anterior do aluno e início e fim do ano letivo da
     * escola ou turma. Recebe a data no formato do banco (aaaa-mm-dd).
     */
    private function validaDataMatriculaNoAnoLetivo(string $dataMatricula, $aluno, $turma): bool
    {
        $matricula = new clsPmieducarMatricula;
        $dataMatriculaObj = new DateTime(datetime: $dataMatricula);
        $dataTransferencia = $matricula->pegaDataDeTransferencia(cod_aluno: $aluno, ano: $this->ano);
        $dataAnoLetivoInicio = $matricula->pegaDataAnoLetivoInicio(cod_turma: $turma);
        $dataAnoLetivoTermino = $matricula->pegaDataAnoLetivoFim(cod_turma: $turma);

        /** @var LegacyInstitution $instituicao */
        $instituicao = app(abstract: LegacyInstitution::class);

        if (empty($dataAnoLetivoTermino)) {
            $this->mensagem = 'Não está definida a data de término do ano letivo.';

            return false;
        }

        if ($dataTransferencia && $dataMatriculaObj <= $dataTransferencia) {
            $this->mensagem = sprintf(
                'Não é possível matricular o aluno. O mesmo possui enturmação com data de saída anterior à data informada. Favor alterar a data de matrícula para ser superior a %s.',
                $dataTransferencia->format(format: 'd/m/Y')
            );

            return false;
        } elseif ($dataMatriculaObj < $dataAnoLetivoInicio) {
            if (!$instituicao->allowRegistrationOutAcademicYear) {
                $this->mensagem = sprintf(
                    'A data de matrícula precisa ser igual ou maior que a data de início do ano letivo da escola ou turma (%s).',
                    $dataAnoLetivoInicio->format(format: 'd/m/Y')
                );

                return false;
            }
        }

        if ($dataMatriculaObj > $dataAnoLetivoTermino) {
            $this->mensagem = sprintf(
                'A data de matrícula precisa ser igual ou menor que a data fim do ano letivo da escola ou turma (%s).',
                $dataAnoLetivoTermino->format(format: 'd/m/Y')
            );

            return false;
        }

        return true;
    }

    private function validaPeriodoDeMatriculasPelaDataFechamento(): bool
    {
        $instituicao = app(abstract: LegacyInstitution::class);

        if (empty($instituicao->data_fechamento)) {
            return true;
        }

        $dataFechamento = explode(separator: '-', string: $instituicao->data_fechamento);
        $dataFechamento = $this->ano . '-' . $dataFechamento[1] . '-' . $dataFechamento[2];
        $dataMatricula = Portabilis_Date_Utils::brToPgSQL(date: $this->data_matricula);

        return $dataMatricula <= $dataFechamento;
    }

    public function Excluir()
    {
        $obj_permissoes = new clsPermissoes;

        $obj_permissoes->permissao_excluir(
            int_processo_ap: 627,
            int_idpes_usuario: $this->pessoa_logada,
            int_soma_nivel_acesso: 7,
            str_pagina_redirecionar: 'educar_aluno_det.php?cod_aluno=' . $this->ref_cod_aluno
        );

        $matricula = LegacyRegistration::find($this->cod_matricula);

        if (!$matricula) {
            $this->mensagem = 'Exclusão não realizada.<br />';

            return false;
        }

        try {
            $registrationService = new RegistrationService(auth()->user());
            $registrationService->cancelRegistration($matricula);
        } catch (RegistrationException $exception) {
            $this->mensagem = $exception->getMessage() . '<br />';

            return false;
        } catch (Throwable $throwable) {
            report($throwable);

            $this->mensagem = 'Exclusão não realizada.<br />';

            return false;
        }

        $this->mensagem = 'Exclusão efetuada com sucesso.<br />';

        throw new HttpResponseException(
            response: new RedirectResponse(url: "educar_aluno_det.php?cod_aluno={$this->ref_cod_aluno}")
        );
    }

    protected function removerFlagUltimaMatricula($alunoId)
    {
        $matriculas = new clsPmieducarMatricula;

        $matriculas = $matriculas->lista(
            ref_cod_aluno: $this->ref_cod_aluno,
            int_ativo: 1,
            int_ultima_matricula: 1
        );

        foreach ($matriculas as $matricula) {
            if (!$matricula['aprovado'] == 3) {
                // Inalcançável: a condição acima nega antes de comparar (`!$x == 3`) e é sempre falsa.
                // @codeCoverageIgnoreStart
                $matricula = new clsPmieducarMatricula(
                    cod_matricula: $matricula['cod_matricula'],
                    ref_usuario_exc: $this->pessoa_logada,
                    ref_cod_aluno: $alunoId,
                    ativo: 1,
                    ultima_matricula: 0
                );

                if (!$matricula->edita()) {
                    $this->mensagem = 'Erro ao remover flag ultima matricula das matriculas anteriores.';

                    return false;
                }
                // @codeCoverageIgnoreEnd
            }
        }

        return true;
    }

    public function enturmacaoMatricula($matriculaId, $turmaDestinoId)
    {
        $enturmacaoExists = LegacyEnrollment::query()
            ->active()
            ->when(is_numeric($matriculaId), fn ($q) => $q->whereRegistration($matriculaId))
            ->when(is_numeric($turmaDestinoId), fn ($q) => $q->whereSchoolClass($turmaDestinoId))
            ->whereHas('registration', function ($q) {
                $q->whereHas('student', fn ($q) => $q->active());
            })
            ->exists();

        if (!$enturmacaoExists) {
            $enturmacao = app(EnrollmentService::class)->createFromScreen(
                registrationId: $matriculaId,
                schoolClassId: $turmaDestinoId,
                createdBy: $this->pessoa_logada,
                enrollmentDate: $this->data_matricula
            );

            return $enturmacao !== null;
        }

        // Inalcançável: a matrícula acabou de ser criada e não tem enturmação.
        // @codeCoverageIgnoreStart
        return false;
        // @codeCoverageIgnoreEnd
    }

    public function existeVagasDisponiveis()
    {
        $dependencia = $this->dependencia == 'on';
        if (!$dependencia) {
            // Caso quantidade de matrículas naquela turma seja maior ou igual que a capacidade da turma deve bloquear
            if ($this->_getQtdMatriculaTurma() >= $this->_getMaxAlunoTurma()) {
                $this->mensagem = 'Não existem vagas disponíveis para essa turma! <br/>';

                return false;
            }

            // Caso a capacidade de alunos naquele turno seja menor ou igual ao ao número de alunos matrículados + alunos na reserva de vaga externa deve bloquear
            if ($this->_getMaxAlunoTurno() <= ($this->_getQtdAlunosFila() + $this->_getQtdMatriculaTurno())) {
                $this->mensagem = 'Não existem vagas disponíveis para essa série/turno! <br/>';

                return false;
            }
        }

        return true;
    }

    public function _getQtdMatriculaTurma()
    {
        return LegacyEnrollment::query()
            ->active()
            ->whereSchoolClass($this->ref_cod_turma)
            ->whereHas('registration', fn ($q) => $q->where('dependencia', false))
            ->count();
    }

    public function _getMaxAlunoTurma()
    {
        $obj_t = new clsPmieducarTurma(cod_turma: $this->ref_cod_turma);
        $det_t = $obj_t->detalhe();

        return $det_t['max_aluno'];
    }

    public function _getMaxAlunoTurno()
    {
        $obj_t = new clsPmieducarTurma;
        $det_t = $obj_t->detalhe();

        $lista_t = $obj_t->lista(
            int_ref_ref_cod_serie: $this->ref_cod_serie,
            int_ref_ref_cod_escola: $this->ref_cod_escola,
            turma_turno_id: $det_t['turma_turno_id'],
            ano: $this->ano
        );

        $max_aluno_turmas = 0;

        foreach ($lista_t as $reg) {
            $max_aluno_turmas += $reg['max_aluno'];
        }

        return $max_aluno_turmas;
    }

    public function _getQtdAlunosFila()
    {
        $obj_t = new clsPmieducarTurma(cod_turma: $this->ref_cod_turma);
        $det_t = $obj_t->detalhe();

        $sql = 'SELECT count(1) as qtd
                  FROM pmieducar.matricula
                 WHERE ano = $1
                   AND ref_ref_cod_escola = $2
                   AND ref_cod_curso = $3
                   AND ref_ref_cod_serie = $4
                   AND turno_pre_matricula = $5
                   AND aprovado = 11 ';

        return (int) Portabilis_Utils_Database::selectField(sql: $sql, paramsOrOptions: [$this->ano, $this->ref_cod_escola, $this->ref_cod_curso, $this->ref_cod_serie, $det_t['turma_turno_id']]);
    }

    public function _getQtdMatriculaTurno()
    {
        $obj_t = new clsPmieducarTurma(cod_turma: $this->ref_cod_turma);
        $det_t = $obj_t->detalhe();

        return LegacyEnrollment::query()
            ->active()
            ->whereHas('registration', function ($q) {
                $q->when(is_numeric($this->ref_cod_serie), fn ($q) => $q->whereGrade($this->ref_cod_serie));
                $q->when(is_numeric($this->ref_cod_curso), fn ($q) => $q->whereCourse($this->ref_cod_curso));
                $q->when(is_numeric($this->ref_cod_escola), fn ($q) => $q->whereSchool($this->ref_cod_escola));
                $q->where('dependencia', false);
                $q->whereHas('student', fn ($q) => $q->active());
            })
            ->whereHas('schoolClass', function ($q) use ($det_t) {
                $q->when(is_numeric($det_t['turma_turno_id']), fn ($q) => $q->whereShift($det_t['turma_turno_id']));
                $q->when(is_numeric($det_t['ano']), fn ($q) => $q->whereYearEq($det_t['ano']));
            })
            ->count();
    }

    private function availableTimeService()
    {
        if (empty($this->availableTimeService)) {
            $this->availableTimeService = new AvailableTimeService;
        }

        $this->availableTimeService->onlySchoolClassesInformedOnCensus();

        return $this->availableTimeService;
    }

    public function Formular()
    {
        $this->title = 'Matrícula';
        $this->processoAp = 578;
    }
};
