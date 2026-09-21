<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Criminal Negativa" de 1º grau (`tipoDocumento` 2, classe `ccri1`) —
 * **só pessoa física**.
 *
 * Emitida em 2026-09-21 (PDF real): *"é expedida a presente certidão por não constar condenação
 * criminal com trânsito em julgado contra a seguinte parte interessada"*.
 *
 * 🔴 **É de CONDENAÇÃO, não de distribuição** — a mesma ressalva do alvará de folha corrida, e o
 * que separa os dois documentos é que o alvará soma a "pena ativa". Por isso a conferência de
 * natureza aqui é ANCORADA: sem as âncoras, a frase deste documento é prefixo da daquele.
 *
 * ⚠️ Recusado para CNPJ na origem, como o alvará.
 */
class TjrsCriminalFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_criminal';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    protected function tipoDocumento(): string
    {
        return '2';
    }

    /**
     * Ancorado nas duas pontas: a natureza do alvará (tipo 0) é esta MESMA frase seguida de
     * "ou pena ativa", e sem o `$` este padrão aceitaria o documento errado.
     * O `\s*` no meio é a cola do gerador ("com trânsitoem julgado").
     */
    protected function natureza(): string
    {
        return '/^condena[çc][ãa]o criminal com tr[âa]nsito\s*em julgado$/iu';
    }

    protected function objeto(): string
    {
        return 'condenação criminal com trânsito em julgado';
    }

    protected function mensagemNegativa(): string
    {
        return 'O TJRS certificou que não consta condenação criminal com trânsito em julgado contra '
            .'a parte, em todas as comarcas do estado. 🔴 Processo criminal em CURSO não é objeto '
            .'desta certidão.';
    }
}
