<?php

namespace App\Services;

use App\Models\LegacyRegistration;
use App\Models\LegacyStudent;
use App\Models\RegistrationStatus;
use App\User;

class StudentSchoolAccessService
{
    public function canEdit(User $user, LegacyStudent|int $student): bool
    {
        $restrictSchoolLevelEditing = config(
            'legacy.app.alunos.restringir_edicao_nivel_escola',
            false
        );

        if (!$restrictSchoolLevelEditing || !$user->isSchooling()) {
            return true;
        }

        $registration = $this->ongoingRegistration($student);

        if (!$registration) {
            return true;
        }

        return $user->schools()
            ->whereKey($registration->ref_ref_cod_escola)
            ->exists();
    }

    public function ongoingRegistration(LegacyStudent|int $student): ?LegacyRegistration
    {
        $studentId = $student instanceof LegacyStudent ? $student->getKey() : $student;

        return LegacyRegistration::query()
            ->where('ref_cod_aluno', $studentId)
            ->where('ativo', 1)
            ->where('aprovado', RegistrationStatus::ONGOING)
            ->orderByDesc('cod_matricula')
            ->first();
    }
}
