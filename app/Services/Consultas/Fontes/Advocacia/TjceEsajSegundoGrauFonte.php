<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Tjce — 2º grau, lido direto do e-SAJ público (`esaj.tjce.jus.br/cposg5`), R$ 0,00.
 *
 * ## O veto que caiu, e por que ele durou (2026-09-02)
 *
 * Este acervo esteve marcado como inexistente com `503`/`404` anotados na config. Os dois
 * códigos eram verdadeiros — do caminho ERRADO. O portal migrou para o SAJ6 e publica o endereço
 * real no próprio menu (`/esaj/api/menus`): é `esaj.tjce.jus.br/cposg5`, não `cposg`.
 *
 * 🔴 E o segundo erro foi de EIXO: a medição buscou por NÚMERO, com números tirados do DJEN cujo
 * permalink já apontava para outro sistema. Este acervo responde por **documento da parte**.
 *
 * ## Medido em 2026-09-02, via proxy BR, sem captcha
 *
 * `DOCPARTE` com o CNPJ `02558157000162`: **431 processos** no contador, na mesma classe CSS
 * (`resultadoPaginacao unj-font unj-lh-32 unj-caption`) que o `ProcessoParser` já extrai.
 * Classes devolvidas: Recurso Inominado e Mandado de Segurança.
 *
 * ⚠️ **O acervo aqui é a TURMA RECURSAL, não as Câmaras.** O órgão que volta é "Fórum das Turmas
 * Recursais" / "2ª TURMA RECURSAL DOS JUIZADOS ESPECIAIS". É instância recursal legítima, mas a
 * tela não pode chamar isso de "segunda instância do Tribunal de Justiça" — quem recorre de vara
 * cível comum no CE não aparece aqui. *
 * ⚠️ `aceitaBuscaPorDocumento()` fica no `true` da base — e é o INVERSO do TJSP. Lá o `cposg`
 * respondeu "Não existem informações" ao `DOCPARTE` (ver `TjspEsajSegundoGrauFonte`), e essa
 * medição correta foi generalizada para a família inteira. O TJSP é a exceção: os portais SAJ6
 * indexam o 2º grau por documento.
 */
class TjceEsajSegundoGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjce_esaj_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjce';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Ceará';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual. */
    public function tribunaisAtendidos(): array
    {
        return ['8.06'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
