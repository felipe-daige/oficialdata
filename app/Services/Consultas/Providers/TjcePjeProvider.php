<?php

namespace App\Services\Consultas\Providers;

/**
 * TJCE pela consulta pública do PJe 1.x — por número (1º e 2º grau) e, desde 13/11/2026, por
 * CPF/CNPJ no 1º grau.
 *
 * O TJCE roda e-SAJ e PJe. O PJe numera `3…` (1º e 2º grau) e recebe do e-SAJ o `0…` migrado com o
 * mesmo número ("Migrado para o PJe"); o e-SAJ não enxerga o `3…`. Caso que abriu a frente:
 * `3036376-49.2024.8.06.0001`, monitorado desde 21/09 e "não localizado" no e-SAJ, com 89 atos no PJe
 * do 1º grau e a apelação no 2º (mesmo número).
 *
 * ## Busca por documento (13/11/2026)
 *
 * Medido do egresso de produção, sem captcha (`executarReCaptcha` segue com `if (false)`):
 * - o campo `fPP:dpDec:documentoParte` só acha o documento **com pontuação**. Dígitos crus voltam a
 *   tabela vazia, sem mensagem — igual a um "nada consta". Por isso o documento sai sempre por
 *   `Documento::formatar`;
 * - a relação para em **30**, os mais antigos, e a origem AVISA ("somente os 30 primeiros", num
 *   `div.alert`): o Banco do Brasil voltou 30 processos de 2000. O filtro de data de autuação
 *   funciona (num domingo, 11 processos; num dia útil, 30 com aviso), então a relação cortada é
 *   dividida por data até cada fatia caber, como no TRF1 e no PJe do TJBA. Dia único acima de 30,
 *   orçamento ou tempo esgotados viram período pendente declarado, nunca ausência;
 * - prova de pessoa física: o CPF da parte de `3091275-26.2026.8.06.0001` (DJEN de 02/11, vazio no
 *   e-SAJ) devolve esse mesmo processo.
 *
 * Só o 1º grau, de propósito: o 2º grau respondeu ao CNPJ, mas a prova de CPF é deste grau.
 * Ligado por `consultas.providers.tjce_pje.busca_documento`.
 *
 * Núcleo e regras comuns: {@see PjeLegadoDocumentoProvider} (busca por documento, extraída daqui em
 * 14/11/2026) e {@see PjeLegadoPorNumeroProvider}. Contrato: docs/provedores/tjce/pje.md.
 */
class TjcePjeProvider extends PjeLegadoDocumentoProvider
{
    public function nome(): string
    {
        return 'tjce_pje';
    }

    protected function instancias(): array
    {
        return [
            'tjce-pje/primeiro-grau' => ['grau' => 1, 'contexto' => '/pje1grau', 'ponto' => 'tjce_pje_primeiro_grau'],
            'tjce-pje/segundo-grau' => ['grau' => 2, 'contexto' => '/pje2grau', 'ponto' => 'tjce_pje_segundo_grau'],
        ];
    }

    protected function chaveConfig(): string
    {
        return 'tjce_pje';
    }

    protected function segmento(): string
    {
        return '806';
    }

    protected function sigla(): string
    {
        return 'TJCE';
    }

    protected function urlPadrao(): string
    {
        return 'https://pje-consulta.tjce.jus.br';
    }

    /** Só o 1º grau: o 2º respondeu ao CNPJ, mas a prova de CPF é deste grau. */
    protected function grausComDocumento(): array
    {
        return [1];
    }
}
