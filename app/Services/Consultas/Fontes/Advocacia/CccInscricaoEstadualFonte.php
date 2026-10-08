<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Ccc\CccConsultaService;
use App\Services\Consultas\Contracts\Fonte;
use App\Support\Uf;

/**
 * Inscrição estadual pelo CCC — Cadastro Centralizado de Contribuinte da SVRS, que reúne o cadastro
 * de ICMS das 27 UFs numa tela só.
 *
 * Existe porque o SINTEGRA não tem caminho nacional: a `sintegra` (InfoSimples) é um roteador sobre
 * 27 raspadores estaduais com a pior taxa da escada, e o web service `CadConsultaCadastro4` só
 * responde em PR/GO para quem não emite NF-e (`257` no resto). O CCC responde para qualquer UF, sem
 * captcha, em ~3 s. Medido em 2026-09-24: SP, MG, RJ, BA e SC com IE, situação e DF-e habilitados.
 *
 * 🔴 **Depende de sessão gov.br humana.** O CCC só abre logado; a sessão vive no Chrome do
 * `login-humano-vnc.sh` (rótulo `govbr`) e é atendida pelo `ccc-atendente.mjs`. Por isso nasce em
 * JANELA FECHADA (`advocacia.fontes_janela_admin`): aparece para todos, só admin executa.
 *
 * Fonte de DADO, sem veredito: IE "Não habilitada" é situação cadastral, não irregularidade fiscal.
 * Consulta pela UF do cadastro do alvo — o CCC exige a UF. Origem gratuita.
 *
 * Docs: docs/provedores/sefaz-rs/sintegra.md · docs/plataforma/camada-consultas/ficha-alvo-painel.md.
 */
class CccInscricaoEstadualFonte implements Fonte
{
    public function chave(): string
    {
        return 'ccc_ie';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'ccc';
    }

    public function slug(): string
    {
        return 'svrs/ccc';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [
            'cnpj' => preg_replace('/\D/', '', (string) ($alvo['cnpj'] ?? $alvo['documento'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ccc_ie', 0.00);
    }

    /** Pronta = o atendente do `rpa-1` está batendo. Sem ele a fonte some da venda, sem cobrar. */
    public function pronta(): bool
    {
        return app(CccConsultaService::class)->atendenteVivo();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! ($alvo['domiciliada_exterior'] ?? false)
            && Uf::valida(is_string($alvo['uf'] ?? null) ? $alvo['uf'] : null)
            && strlen((string) ($this->params($alvo)['cnpj'] ?? '')) === 14;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O CCC exige a UF da sede, e ela não foi identificada no cadastro deste CNPJ. '
            .'Consulte o cadastro na Receita antes. Nada foi cobrado.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = array_values((array) ($raw['registros'] ?? []));
            $principal = CccConsultaService::principal($registros) ?? [];
            // `inscricao_estadual` só quando inequívoca: é a chave que o `AtualizarFichaCadastralService`
            // grava no cadastro. Ambígua, sai `multiplas_ies` + `ie_sugerida` e ninguém grava nada.
            $inequivoca = CccConsultaService::inequivoca($registros);
            $ambigua = $inequivoca === null && count($registros) > 1;

            return $this->bloco([
                'status_consulta' => 'SUCESSO',
                'uf' => $principal['uf'] ?? ($raw['uf'] ?? null),
                'inscricao_estadual' => $inequivoca['ie'] ?? null,
                'multiplas_ies' => $ambigua ?: null,
                'ie_sugerida' => $ambigua ? ($principal['ie'] ?? null) : null,
                'situacao' => $principal['situacao_ie'] ?? null,
                'tipo_ie' => $principal['tipo_ie'] ?? null,
                'situacao_cnpj' => $principal['situacao_documento'] ?? null,
                'dfe_habilitados' => $principal['dfe_habilitados'] ?? null,
                'total_registros' => count($registros),
                // Em ordem de preferência (a sugerida primeiro) e com o PAPEL de cada IE escrito: sem
                // isso o card do lote 765 listava duas IEs na ordem do CCC e o usuário não sabia qual usar.
                'registros' => array_map(fn (array $r) => array_filter([
                    'uf' => $r['uf'] ?? null,
                    'inscricao_estadual' => $r['ie'] ?? null,
                    'tipo_ie' => $r['tipo_ie'] ?? null,
                    'situacao' => $r['situacao_ie'] ?? null,
                    'observacao' => count($registros) > 1 ? $this->papel($r, ($r['ie'] ?? null) === ($principal['ie'] ?? null)) : null,
                    'situacao_cnpj' => $r['situacao_documento'] ?? null,
                    'dfe_habilitados' => $r['dfe_habilitados'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''), CccConsultaService::ordenadas($registros)),
                'mensagem' => $this->mensagem($registros, $principal, (string) ($raw['uf'] ?? ''), $ambigua),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            $uf = (string) ($raw['uf'] ?? '');

            return $this->bloco([
                'status_consulta' => 'NAO_ENCONTRADO',
                'uf' => $uf ?: null,
                'total_registros' => 0,
                'registros' => [],
                // Descritivo: não ter IE na UF da sede é comum (prestador de serviço) e não é
                // irregularidade — o CCC só lista contribuintes de ICMS.
                'mensagem' => 'Sem inscrição estadual para este CNPJ'.($uf !== '' ? " em {$uf}" : '')
                    .' no Cadastro Centralizado de Contribuintes. Empresas só de serviço normalmente não têm IE.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /**
     * Com mais de uma IE, a mensagem lista TODAS — um CNPJ pode ter IE normal, de produtor rural e de
     * substituto tributário na mesma UF, e citar só a principal esconderia as outras (lote 764).
     *
     * @param  list<array<string, string>>  $registros
     * @param  array<string, string>  $principal
     */
    private function mensagem(array $registros, array $principal, string $uf, bool $ambigua = false): ?string
    {
        if (! isset($principal['ie'])) {
            return null;
        }

        $uf = $principal['uf'] ?? $uf;
        if (count($registros) === 1) {
            return "IE {$principal['ie']} em {$uf} ({$principal['situacao_ie']}), no Cadastro Centralizado de Contribuintes.";
        }

        // A RESPOSTA vem primeiro: o card corta a mensagem em ~110 caracteres, e antes a parte que
        // dizia o que fazer era justamente a que sumia (lote 765).
        $outras = array_map(
            fn (array $r) => "{$r['ie']} ({$r['tipo_ie']})",
            array_values(array_filter(CccConsultaService::ordenadas($registros), fn (array $r) => ($r['ie'] ?? null) !== $principal['ie'])),
        );

        return count($registros)." inscrições estaduais em {$uf}. Sugerida: {$principal['ie']} ({$principal['tipo_ie']}). "
            .'Também: '.implode('; ', $outras).'. '
            .($ambigua
                ? 'Nenhuma foi gravada no cadastro: confirme na ficha do consultado.'
                : 'A sugerida é a usada no cadastro.');
    }

    /** O que cada IE é, em uma frase — a coluna "Observação" do card. */
    private function papel(array $r, bool $sugerida): string
    {
        $tipo = mb_strtolower($r['tipo_ie'] ?? '');
        $papel = match (true) {
            str_contains($tipo, 'substitut') => 'Inscrição auxiliar, só para obrigações de substituição tributária de ICMS',
            str_contains($tipo, 'produtor') => 'Inscrição de produtor rural',
            str_contains($tipo, 'normal') => 'Inscrição da atividade (contribuinte normal de ICMS)',
            default => 'Outra inscrição no cadastro de ICMS',
        };

        return $sugerida ? "Sugerida para o cadastro · {$papel}" : $papel;
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
