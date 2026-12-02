<?php

namespace Tests\Unit\Services;

use App\Models\LegacySchool;
use App\Models\LegacyStudent;
use App\Models\LegacyUser;
use App\Models\LegacyUserType;
use App\Models\RegistrationStatus;
use App\Services\StudentSchoolAccessService;
use Database\Factories\LegacyRegistrationFactory;
use Database\Factories\LegacySchoolFactory;
use Database\Factories\LegacyStudentFactory;
use Database\Factories\LegacyUserFactory;
use Database\Factories\LegacyUserTypeFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StudentSchoolAccessServiceTest extends TestCase
{
    use DatabaseTransactions;

    private StudentSchoolAccessService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new StudentSchoolAccessService;
    }

    public function test_student_without_ongoing_registration_can_be_edited(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', true);

        $user = $this->createSchoolLevelUser();
        $student = LegacyStudentFactory::new()->create();

        $this->assertTrue($this->service->canEdit($user, $student));
    }

    public function test_school_level_user_from_registration_school_can_edit_ongoing_student(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', true);

        $user = $this->createSchoolLevelUser();
        $school = LegacySchoolFactory::new()->create();
        $student = LegacyStudentFactory::new()->create();

        $user->schools()->attach($school);
        $this->createOngoingRegistration($student, $school);

        $this->assertTrue($this->service->canEdit($user, $student));
    }

    public function test_school_level_user_from_another_school_cannot_edit_ongoing_student(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', true);

        $user = $this->createSchoolLevelUser();
        $user->schools()->attach(LegacySchoolFactory::new()->create());

        $student = LegacyStudentFactory::new()->create();
        $this->createOngoingRegistration($student, LegacySchoolFactory::new()->create());

        $this->assertFalse($this->service->canEdit($user, $student));
    }

    public function test_school_level_user_can_edit_student_from_another_school_when_restriction_is_disabled(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', false);

        $user = $this->createSchoolLevelUser();
        $student = LegacyStudentFactory::new()->create();
        $this->createOngoingRegistration($student, LegacySchoolFactory::new()->create());

        $this->assertTrue($this->service->canEdit($user, $student));
    }

    public function test_admin_can_edit_ongoing_student_from_any_school(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', true);

        $user = LegacyUserFactory::new()->admin()->create();
        $student = LegacyStudentFactory::new()->create();
        $this->createOngoingRegistration($student, LegacySchoolFactory::new()->create());

        $this->assertTrue($this->service->canEdit($user, $student));
    }

    public function test_institutional_user_can_edit_ongoing_student_from_any_school(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', true);

        $user = LegacyUserFactory::new()->institutional()->create();
        $student = LegacyStudentFactory::new()->create();
        $this->createOngoingRegistration($student, LegacySchoolFactory::new()->create());

        $this->assertTrue($this->service->canEdit($user, $student));
    }

    public function test_finished_registration_does_not_restrict_school_level_user(): void
    {
        config()->set('legacy.app.alunos.restringir_edicao_nivel_escola', true);

        $user = $this->createSchoolLevelUser();
        $student = LegacyStudentFactory::new()->create();

        LegacyRegistrationFactory::new()->create([
            'ref_cod_aluno' => $student,
            'ref_ref_cod_escola' => LegacySchoolFactory::new()->create(),
            'ativo' => 1,
            'aprovado' => RegistrationStatus::APPROVED,
        ]);

        $this->assertTrue($this->service->canEdit($user, $student));
    }

    private function createSchoolLevelUser(): LegacyUser
    {
        return LegacyUserFactory::new()->create([
            'ref_cod_tipo_usuario' => LegacyUserTypeFactory::new()->create([
                'nivel' => LegacyUserType::LEVEL_SCHOOLING,
            ]),
        ]);
    }

    private function createOngoingRegistration(LegacyStudent $student, LegacySchool $school): void
    {
        LegacyRegistrationFactory::new()->create([
            'ref_cod_aluno' => $student,
            'ref_ref_cod_escola' => $school,
            'ativo' => 1,
            'aprovado' => RegistrationStatus::ONGOING,
        ]);
    }
}
