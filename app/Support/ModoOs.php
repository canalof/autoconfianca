<?php

namespace App\Support;

use App\Models\Empresa;

/** OS simples (como no Oficina Inteligente): sem etapa de aprovação, só "em aberto" e "fechada". */
class ModoOs
{
    private static array $cache = [];

    public static function simples(): bool
    {
        $id = Tenant::id();
        if (! $id) {
            return false;
        }

        return self::$cache[$id] ??= (bool) Empresa::whereKey($id)->value('os_simples');
    }

    public static function limpar(): void
    {
        self::$cache = [];
    }
}
