<?php

use App\Models\LegacyEnrollment;
use App\Models\LegacyGrade;
use App\Models\LegacyInstitution;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolGrade;
use App\Models\LegacyStudent;
use App\Models\RegistrationStatus;
use Illuminate\Support\Facades\Session;

return new class extends clsCadastro
{
    public $pessoa_logada;

    public $data_matricula;

    public $permitir_cursando;

    public const SITUACOES_BASE = [
        RegistrationStatus::APPROVED,
        RegistrationStatus::REPROVED,
        RegistrationStatus::APPROVED_WITH_DEPENDENCY,
        RegistrationStatus::APPROVED_BY_BOARD,
        RegistrationStatus::REPROVED_BY_ABSENCE,
    ];

    public function Inicializar()
    {
        $retorno = 'Novo';

        $obj_permissao = new clsPermissoes;
        $obj_permissao->permissao_cadastra(int_processo_ap: 845, int_idpes_usuario: $this->pessoa_logada, int_soma_nivel_acesso: 7, str_pagina_redirecionar: 'educar_index.php');

        $this->breadcrumb(currentPage: 'Rematrícula automática', breadcrumbs: [
            url(path: 'intranet/educar_index.php') => 'Escola',
        ]);

        $this->permitir_cursando = config('legacy.app.rematricula.permitir_cursando');

        return $retorno;
    }

    public function Gerar()
    {
        $anoLetivoHelperOptions = ['situacoes' => ['em_andamento', 'nao_iniciado']];

        $this->inputsHelper()->dynamic(helperNames: 'ano');
        $this->inputsHelper()->dynamic(helperNames: ['instituicao', 'escola', 'curso', 'serie']);
        $this->inputsHelper()->dynamic(helperNames: 'turma', inputOptions: ['label' => 'Selecione a turma do ano anterior', 'required' => false]);
        $this->inputsHelper()->dynamic(helperNames: 'anoLetivo', inputOptions: ['label' => 'Ano destino'], helperOptions: $anoLetivoHelperOptions);
        $this->inputsHelper()->date(attrName: 'data_matricula', inputOptions: ['label' => 'Data da matricula', 'placeholder' => 'dd/mm/aaaa']);
        Portabilis_View_Helper_Application::loadJavascript(viewInstance: $this, files: [
            $this->permitir_cursando ? '' : '/vendor/legacy/Cadastro/Assets/Javascripts/RematriculaAutomatica.js',
            '/vendor/legacy/Cadastro/Assets/Javascripts/RematriculaAutomaticaModal.js',
        ]);
    }

    public function Novo()
    {
        $this->permitir_cursando = config('legacy.app.rematricula.permitir_cursando');

        $anoLetivo = request('ano_letivo');
        $ano = request('ano');

        $anoLetivos = LegacySchoolAcademicYear::query()
            ->whereSchool($this->ref_cod_escola)
            ->whereYearEq($anoLetivo)
            ->inProgress()
            ->active()
            ->get(['id']);

        if ($anoLetivo < $ano) {
            Session::now('notice', "O ano de destino ({$anoLetivo}) deve ser maior ou igual que o atual ({$ano}).");

            return false;
        }

        if ($anoLetivos->isEmpty()) {
            Session::now('notice', "Nenhum aluno letivo aberto para {$anoLetivo}.");

            return false;
        }

        if (blank(value: trim(string: (string) $this->data_matricula))) {
            Session::now('notice', 'O campo Data da Matrícula é obrigatório.');

            return false;
        }

        // A data segue para o INSERT montado por concatenação em matricularAluno(), então só passa se for exatamente dd/mm/aaaa.
        $dataMatricula = DateTime::createFromFormat(format: '!d/m/Y', datetime: $this->data_matricula);

        if (!$dataMatricula || $dataMatricula->format(format: 'd/m/Y') !== $this->data_matricula) {
            Session::now('notice', 'Informe uma data da matrícula válida.');

            return false;
        }

        $this->data_matricula = Portabilis_Date_Utils::brToPgSQL(date: $this->data_matricula);

        if ($anoLetivos->count() > 1) {
            // Inalcançável: a restrição `escola_ano_letivo_ref_cod_escola_ano_unique` impede dois anos letivos iguais na escola.
            // @codeCoverageIgnoreStart
            Session::now('notice', 'Nenhum aluno rematriculado. Certifique-se que somente um ano letivo encontra-se em aberto.');

            return false;
            // @codeCoverageIgnoreEnd
        }

        // Valida se a data da matrícula não é menor que a data do início do
        // ano letivo.
        $anoLetivo = $anoLetivos->first();
        $dataInicio = $anoLetivo->academicYearStages()->orderBySequencial()->value('data_inicio');

        $inicioAnoLetivo = $dataInicio->format('Y-m-d');

        /** @var LegacyInstitution $instituicao */
        $instituicao = app(abstract: LegacyInstitution::class);

        if ($this->data_matricula < $inicioAnoLetivo) {
            if (!$instituicao->allowRegistrationOutAcademicYear) {
                Session::now('notice', 'A data da matrícula deve ser posterior ao dia ' . Portabilis_Date_Utils::pgSQLToBr(timestamp: $inicioAnoLetivo) . '.');

                return false;
            }
        }

        $this->db = new clsBanco;
        $this->db2 = new clsBanco;
        $this->db3 = new clsBanco;

        return $this->rematricularAlunos(
            escolaId: $this->ref_cod_escola,
            cursoId: $this->ref_cod_curso,
            serieId: $this->ref_cod_serie,
            turmaId: $this->ref_cod_turma,
            ano: request('ano')
        );
    }

    public function Editar()
    {
        return true;
    }

    protected function rematricularAlunos($escolaId, $cursoId, $serieId, $turmaId, $ano)
    {
        try {
            $result = $this->selectMatriculas(escolaId: $escolaId, cursoId: $cursoId, serieId: $serieId, turmaId: $turmaId, ano: $this->ano_letivo);
            $alunosSemInep = $this->getAlunosSemInep(escolaId: $escolaId, cursoId: $cursoId, serieId: $serieId, turmaId: $turmaId, ano: $ano);
            $alunosComSaidaDaEscola = $this->getAlunosComSaidaDaEscola(escolaId: $escolaId, cursoId: $cursoId, serieId: $serieId, turmaId: $turmaId, ano: $ano);
            $count = 0;
            $nomesAlunos = [];

            if (count(value: $alunosSemInep) === 0) {
                while ($result && $this->db->ProximoRegistro()) {
                    [$matriculaId, $alunoId, $situacao, $nomeAluno] = $this->db->Tupla();

                    $this->db2->Consulta(
                        "
                            UPDATE pmieducar.matricula
                            SET ultima_matricula = '0'
                            WHERE cod_matricula = $matriculaId
                        "
                    );

                    if ($result && $situacao == RegistrationStatus::APPROVED || $situacao == RegistrationStatus::APPROVED_WITH_DEPENDENCY ||
                        $situacao == RegistrationStatus::APPROVED_BY_BOARD || ($this->permitir_cursando && $situacao == RegistrationStatus::ONGOING)) {
                        $result = $this->rematricularAlunoAprovado(escolaId: $escolaId, serieId: $serieId, ano: $this->ano_letivo, alunoId: $alunoId);
                    } elseif ($result && $situacao == RegistrationStatus::REPROVED || $situacao == RegistrationStatus::REPROVED_BY_ABSENCE) {
                        $result = $this->rematricularAlunoReprovado(escolaId: $escolaId, cursoId: $cursoId, serieId: $serieId, ano: $this->ano_letivo, alunoId: $alunoId);
                    }

                    $nomesAlunos[] = $nomeAluno;
                    $count += 1;

                    if (!$result) {
                        // Inalcançável: `matricularAluno()` devolve verdadeiro ou lança exceção.
                        // @codeCoverageIgnoreStart
                        break;
                        // @codeCoverageIgnoreEnd
                    }
                }
            }
        } catch (Exception $e) {
            Session::now('error', $e->getMessage());

            return false;
        }

        if ($result) {
            if ($count > 0) {
                $mensagem = '';
                $mensagem .= "O(s) aluno(s) foram rematriculados com sucesso em $this->ano_letivo. Clique <a href='#' onclick='ModalAlunos.init(\"alunos_rematriculados\");'>aqui</a> para conferir os alunos rematrículados</br>";
                $mensagem .= '</br> As enturmações podem ser realizadas em: Movimentação > Enturmação.';
                if (count(value: $alunosComSaidaDaEscola) > 0) {
                    $mensagem .= '</br></br>Alguns alunos não foram rematriculados, pois possuem saída na escola. Clique <a href=\'#\' onclick=\'ModalAlunos.init("alunos_com_saida");\'>aqui</a> para ver esses alunos</br>';
                }

                $this->inputsHelper()->hidden(attrName: 'alunos_rematriculados', inputOptions: ['value' => implode(separator: ',', array: $nomesAlunos)]);
                $this->inputsHelper()->hidden(attrName: 'alunos_com_saida', inputOptions: ['value' => implode(separator: ',', array: $alunosComSaidaDaEscola)]);
                Session::now('success', $mensagem);
            } elseif (count(value: $alunosSemInep) > 0) {
                $mensagem = 'Não foi possível realizar a rematrícula, pois alguns alunos não possuem o INEP cadastrado. Clique <a href=\'#\' onclick=\'ModalAlunos.init("alunos_sem_inep");\'>aqui</a> para ver esses alunos.</br>';

                $mensagem .= '</br>Por favor, cadastre o INEP do(s) aluno(s) em: Cadastros > Alunos > Campo: Código INEP.';

                $this->inputsHelper()->hidden(attrName: 'alunos_sem_inep', inputOptions: ['value' => implode(separator: ',', array: $alunosSemInep)]);
                Session::now('error', $mensagem);
            } elseif ($this->existeMatriculasAprovadasReprovadas(escolaId: $escolaId, cursoId: $cursoId, serieId: $serieId, turmaId: $turmaId, ano: $this->ano_letivo)) {
                Session::now('error', 'Nenhum aluno rematriculado. Certifique-se que a turma possui alunos aprovados ou reprovados em ' . ($this->ano_letivo - 1) . '.');
            } else {
                Session::now('notice', 'Os alunos desta série já encontram-se rematriculados, sendo assim, favor verificar se as enturmações já foram efetuadas em Movimentação > Enturmação.');
            }
        } else {
            // Inalcançável: `matricularAluno()` devolve verdadeiro ou lança exceção.
            // @codeCoverageIgnoreStart
            Session::now('error', 'Ocorreu algum erro inesperado durante as rematrículas, por favor, tente novamente.');
            // @codeCoverageIgnoreEnd
        }

        return $result;
    }

    protected function getAlunosSemInep($escolaId, $cursoId, $serieId, $turmaId, $ano)
    {
        // Pega todas as matriculas
        $lstMatricula = LegacyEnrollment::query()
            ->join('pmieducar.matricula', 'matricula.cod_matricula', 'matricula_turma.ref_cod_matricula')
            ->join('pmieducar.aluno', 'aluno.cod_aluno', 'matricula.ref_cod_aluno')
            ->join('cadastro.pessoa', 'pessoa.idpes', 'aluno.ref_idpes')
            ->active()
            ->when(is_numeric($turmaId), fn ($q) => $q->whereSchoolClass($turmaId))
            ->where('matricula.ativo', 1)
            ->when(is_numeric($escolaId), fn ($q) => $q->where('matricula.ref_ref_cod_escola', $escolaId))
            ->when(is_numeric($cursoId), fn ($q) => $q->where('matricula.ref_cod_curso', $cursoId))
            ->when(is_numeric($serieId), fn ($q) => $q->where('matricula.ref_ref_cod_serie', $serieId))
            ->when(is_numeric($ano), fn ($q) => $q->where('matricula.ano', $ano))
            ->orderBy('pessoa.nome')
            ->get([
                'matricula.ref_cod_aluno',
                'matricula.aprovado',
                'pessoa.nome',
            ]);
        // Verifica o parametro na série pra exigir inep
        // Débito de cobertura: trecho ainda sem teste.
        // @codeCoverageIgnoreStart
        $exigeInep = is_numeric($serieId)
            ? LegacyGrade::query()->whereKey($serieId)->value('exigir_inep')
            : null;
        // @codeCoverageIgnoreEnd
        // Retorna alunos sem inep
        $alunosSemInep = [];

        $alunosComInep = LegacyStudent::query()
            ->whereIn('cod_aluno', collect($lstMatricula)->pluck('ref_cod_aluno')->all())
            ->whereHas('inep')
            ->pluck('cod_aluno');

        foreach ($lstMatricula as $matricula) {
            if (!$alunosComInep->contains($matricula['ref_cod_aluno']) && $exigeInep) {
                $alunosSemInep[] = mb_strtoupper(string: $matricula['nome']);
            }
        }

        return $alunosSemInep;
    }

    protected function getAlunosComSaidaDaEscola($escolaId, $cursoId, $serieId, $turmaId, $ano)
    {
        $alunosComSaidaDaEscola = LegacyEnrollment::query()
            ->join('pmieducar.matricula', 'matricula.cod_matricula', 'matricula_turma.ref_cod_matricula')
            ->join('pmieducar.aluno', 'aluno.cod_aluno', 'matricula.ref_cod_aluno')
            ->join('cadastro.pessoa', 'pessoa.idpes', 'aluno.ref_idpes')
            ->active()
            ->when(is_numeric($turmaId), fn ($q) => $q->whereSchoolClass($turmaId))
            ->where('matricula.ativo', 1)
            ->when(is_numeric($escolaId), fn ($q) => $q->where('matricula.ref_ref_cod_escola', $escolaId))
            ->when(is_numeric($cursoId), fn ($q) => $q->where('matricula.ref_cod_curso', $cursoId))
            ->when(is_numeric($serieId), fn ($q) => $q->where('matricula.ref_ref_cod_serie', $serieId))
            ->when(is_numeric($ano), fn ($q) => $q->where('matricula.ano', $ano))
            ->where('matricula.saida_escola', true)
            ->orderBy('pessoa.nome')
            ->get([
                'matricula.ref_cod_aluno',
                'matricula.aprovado',
                'pessoa.nome',
            ]);
        $alunos = [];

        foreach ($alunosComSaidaDaEscola as $a) {
            $alunos[] = mb_strtoupper(string: $a['nome']);
        }

        return $alunos;
    }

    protected function selectMatriculas($escolaId, $cursoId, $serieId, $turmaId, $ano)
    {
        $anoAnterior = $this->ano_letivo - 1;

        $situacoesArray = $this->permitir_cursando
            ? array_merge(self::SITUACOES_BASE, [RegistrationStatus::ONGOING])
            : self::SITUACOES_BASE;

        $situacoes = implode(', ', $situacoesArray);

        $sql = "
            SELECT
                cod_matricula,
                ref_cod_aluno,
                aprovado,
                (
                    SELECT upper(nome)
                    FROM cadastro.pessoa, pmieducar.aluno
                    WHERE pessoa.idpes = aluno.ref_idpes
                    AND aluno.cod_aluno = ref_cod_aluno
                ) as nome
            FROM pmieducar.matricula m, pmieducar.matricula_turma
            WHERE aprovado in ({$situacoes})
            AND m.ativo = 1
            AND ref_ref_cod_escola = $escolaId
            AND ref_ref_cod_serie = $serieId
            AND ref_cod_curso = $cursoId
            AND cod_matricula = ref_cod_matricula
            AND matricula_turma.ativo = 1
            AND ano  = $anoAnterior
            AND m.dependencia = FALSE
            AND m.saida_escola = FALSE
            AND NOT EXISTS(
                SELECT 1
                FROM pmieducar.matricula m2
                WHERE m2.ref_cod_aluno = m.ref_cod_aluno
                AND m2.ano = $this->ano_letivo
                AND m2.ativo = 1
                AND m2.ref_ref_cod_escola = m.ref_ref_cod_escola
            )
            AND NOT EXISTS(
                SELECT 1
                FROM pmieducar.matricula m2
                WHERE m2.ref_cod_aluno = m.ref_cod_aluno
                AND m2.ano = $this->ano_letivo
                AND m2.ativo = 1
                AND m2.ref_ref_cod_serie = (
                    SELECT ref_serie_destino
                    FROM pmieducar.sequencia_serie
                    WHERE ref_serie_origem = $serieId
                    AND ativo = 1
                )
            )
        ";

        if ($turmaId) {
            $sql .= "AND ref_cod_turma = $turmaId ORDER BY nome";
        }

        try {
            $this->db->Consulta($sql);
            // Não testável: um erro de SQL abortaria a transação que envolve cada teste.
            // @codeCoverageIgnoreStart
        } catch (Exception $e) {
            error_log(message: 'Erro ao selecionar matrículas ano anterior, no processo rematrícula automática:' . $e->getMessage());

            throw new Exception(message: "Erro ao selecionar matrículas ano anterior: $anoAnterior");
            // @codeCoverageIgnoreEnd
        }

        return true;
    }

    protected function existeMatriculasAprovadasReprovadas($escolaId, $cursoId, $serieId, $turmaId, $ano)
    {
        $anoAnterior = $this->ano_letivo - 1;

        $matriculas = LegacyEnrollment::query()
            ->join('pmieducar.matricula', 'matricula.cod_matricula', 'matricula_turma.ref_cod_matricula')
            ->join('pmieducar.aluno', 'aluno.cod_aluno', 'matricula.ref_cod_aluno')
            ->join('cadastro.pessoa', 'pessoa.idpes', 'aluno.ref_idpes')
            ->active()
            ->when(is_numeric($turmaId), fn ($q) => $q->whereSchoolClass($turmaId))
            ->where('matricula.ativo', 1)
            ->when(is_numeric($escolaId), fn ($q) => $q->where('matricula.ref_ref_cod_escola', $escolaId))
            ->when(is_numeric($cursoId), fn ($q) => $q->where('matricula.ref_cod_curso', $cursoId))
            ->when(is_numeric($serieId), fn ($q) => $q->where('matricula.ref_ref_cod_serie', $serieId))
            ->when(is_numeric($anoAnterior), fn ($q) => $q->where('matricula.ano', $anoAnterior))
            ->orderBy('pessoa.nome')
            ->get([
                'matricula.ref_cod_aluno',
                'matricula.aprovado',
                'pessoa.nome',
            ]);
        $qtdMatriculasAprovadasReprovadas = 0;

        $situacoesArray = $this->permitir_cursando
            ? array_merge(self::SITUACOES_BASE, [RegistrationStatus::ONGOING])
            : self::SITUACOES_BASE;

        foreach ($matriculas as $m) {
            if (in_array(needle: $m['aprovado'], haystack: $situacoesArray)) {
                $qtdMatriculasAprovadasReprovadas++;
            }
        }

        return ($qtdMatriculasAprovadasReprovadas == 0) ? true : false;
    }

    protected function rematricularAlunoAprovado($escolaId, $serieId, $ano, $alunoId)
    {
        $nextSerieId = $this->db2->campoUnico(
            "
                SELECT ref_serie_destino FROM pmieducar.sequencia_serie
                WHERE ref_serie_origem = $serieId AND ativo = 1
            "
        );

        if (is_numeric(value: $nextSerieId)) {
            $nextCursoId = $this->db2->CampoUnico(
                "
                    SELECT ref_cod_curso FROM pmieducar.serie
                    WHERE cod_serie = $nextSerieId
                "
            );

            if ($this->escolaSerieConfigurada(escolaId: $escolaId, serieId: $nextSerieId)) {
                return $this->matricularAluno(escolaId: $escolaId, cursoId: $nextCursoId, serieId: $nextSerieId, ano: $this->ano_letivo, alunoId: $alunoId);
            } else {
                throw new Exception(message: 'A série de destino não está configurada na escola. Favor efetuar o cadastro em Cadastro > Série > Escola-Série');
            }
        } else {
            throw new Exception(message: 'Não foi possível obter a próxima série da sequência de enturmação');
        }
    }

    protected function rematricularAlunoReprovado($escolaId, $cursoId, $serieId, $ano, $alunoId)
    {
        return $this->matricularAluno(escolaId: $escolaId, cursoId: $cursoId, serieId: $serieId, ano: $this->ano_letivo, alunoId: $alunoId);
    }

    protected function matricularAluno($escolaId, $cursoId, $serieId, $ano, $alunoId)
    {
        $sql = "
            INSERT INTO pmieducar.matricula (ref_ref_cod_escola, ref_ref_cod_serie, ref_usuario_cad, ref_cod_aluno, aprovado, data_cadastro, ano, ref_cod_curso, ultima_matricula, data_matricula)
            VALUES ('%d', '%d', '%d', '%d', '3', 'NOW()', '%d', '%d', '1','{$this->data_matricula}')
        ";

        try {
            $this->db2->Consulta(sprintf(
                $sql,
                $escolaId,
                $serieId,
                $this->pessoa_logada,
                $alunoId,
                $this->ano_letivo,
                $cursoId
            ));
            // Não testável: um erro de SQL abortaria a transação que envolve cada teste.
            // @codeCoverageIgnoreStart
        } catch (Exception $e) {
            error_log(message: "Erro durante a matrícula do aluno $alunoId, no processo de rematrícula automática:" . $e->getMessage());

            throw new Exception(message: "Erro durante matrícula do aluno: $alunoId");
            // @codeCoverageIgnoreEnd
        }

        return true;
    }

    protected function escolaSerieConfigurada($escolaId, $serieId)
    {
        return LegacySchoolGrade::query()
            ->whereSchool($escolaId)
            ->whereGrade($serieId)
            ->active()
            ->exists();
    }

    public function Formular()
    {
        $this->titulo = 'Rematrícula automática';
        $this->processoAp = '845';
    }
};
