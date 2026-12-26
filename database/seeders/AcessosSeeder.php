<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Permissões e perfis, juntos e nesta ordem: o PerfilSeeder só dá aos perfis que
 * já existem as permissões criadas na mesma execução do PermissionSeeder. O
 * deploy.sh roda este seeder, para que permissões novas cheguem à produção sem
 * desfazer o que o administrador mudou na tela.
 */
class AcessosSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([PermissionSeeder::class, PerfilSeeder::class]);
    }
}
