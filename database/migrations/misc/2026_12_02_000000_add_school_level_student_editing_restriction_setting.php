<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddSchoolLevelStudentEditingRestrictionSetting extends Migration
{
    private const KEY = 'legacy.app.alunos.restringir_edicao_nivel_escola';

    public function up()
    {
        if (DB::table('settings')->where('key', self::KEY)->exists()) {
            return;
        }

        $categoryId = DB::table('settings_categories')
            ->where('name', 'Administrativo')
            ->value('id');

        DB::table('settings')->insert([
            'key' => self::KEY,
            'value' => '0',
            'type' => 'boolean',
            'description' => 'Bloquear usuários do nível Escola de editar alunos cursando em outras escolas',
            'setting_category_id' => $categoryId,
            'hint' => 'Quando marcado, usuários do nível Escola só podem editar alunos cursando nas escolas às quais estão vinculados. Poli-institucional e institucional continuam com acesso a todos os alunos.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down()
    {
        DB::table('settings')->where('key', self::KEY)->delete();
    }
}
