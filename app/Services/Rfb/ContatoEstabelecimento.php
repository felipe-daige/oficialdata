<?php

namespace App\Services\Rfb;

use App\Support\Cnpj;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Leitura em lote dos contatos oficiais projetados do dump mensal da RFB. */
class ContatoEstabelecimento
{
    public function disponivel(): bool
    {
        $forcado = config('rfb.estabelecimentos.disponivel_forcado');

        if ($forcado !== null) {
            return (bool) $forcado;
        }

        // 🔴 Há LINHA, não "a view existe": tabela de carga é `unlogged` e crash do Postgres a
        // trunca deixando a view de pé (2026-10-24, 60,5 milhões de contatos sumiram em silêncio).
        // Ver o incidente completo no docblock de `ParticipacaoSocietaria::disponivel()`.
        return Cache::remember('rfb:estabelecimentos-contatos:disponivel', 300, function (): bool {
            try {
                return (bool) (DB::connection('rfb')
                    ->selectOne('select exists(select 1 from estabelecimentos_contatos) as tem')
                    ->tem ?? false);
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /** Mês (AAAA-MM) da base da Receita publicada aqui. É até quando o contato constava, não quando alguém o viu. */
    public function competencia(): ?string
    {
        try {
            $mes = Cache::remember('rfb:estabelecimentos-contatos:competencia', 3600,
                fn () => app(SincronizacaoEstabelecimentos::class)->publicada());
        } catch (\Throwable) {
            return null;
        }

        return preg_match('/^\d{4}-\d{2}$/', (string) $mes) === 1 ? $mes : null;
    }

    /** @param list<string> $cnpjs @return array<string,array{telefone_1:?string,telefone_2:?string,email:?string}> */
    public function buscarMuitos(array $cnpjs): array
    {
        // 🔴 `normalizar`, NÃO `digitos`: o CNPJ é ALFANUMÉRICO desde a IN RFB 2.229/2024, e a
        // tabela de contatos já guarda esses documentos como o dump os publica. Com `digitos` a
        // ordem `E08G` virava `08`, o documento caía para 12 caracteres, `valido()` reprovava e o
        // CNPJ sumia do `whereIn` — contato NUNCA encontrado, sem erro nenhum. Escrita corrigida
        // no `ImportadorEstabelecimentos` e leitura corrigida aqui: são o mesmo bug, dos dois lados.
        $cnpjs = array_values(array_unique(array_filter(array_map(
            static fn ($cnpj) => Cnpj::normalizar((string) $cnpj),
            $cnpjs,
        ), static fn (string $cnpj) => Cnpj::valido($cnpj))));

        if ($cnpjs === [] || ! $this->disponivel()) {
            return [];
        }

        try {
            return DB::connection('rfb')->table('estabelecimentos_contatos')
                ->whereIn('cnpj', $cnpjs)
                ->get(['cnpj', 'telefone_1', 'telefone_2', 'email'])
                ->mapWithKeys(static fn ($linha) => [(string) $linha->cnpj => [
                    'telefone_1' => $linha->telefone_1,
                    'telefone_2' => $linha->telefone_2,
                    'email' => $linha->email,
                ]])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
