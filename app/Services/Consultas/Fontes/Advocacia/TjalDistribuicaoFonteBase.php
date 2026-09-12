<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * As certidões de distribuição do TJAL pelo SAJ, sobre a base comum
 * {@see SajDistribuicaoDiretaFonteBase}.
 *
 * 🟢 **Não é caminho direto de nada — é produto novo.** TJSP e TJMS nasceram substituindo uma
 * revenda; o TJAL não tem revenda para substituir: não existe slug `tribunal/tjal/*` no catálogo
 * da InfoSimples (conferido 2026-09-12). Por isso estas chaves NÃO entram em
 * `CaminhoDiretoResolver::CAMINHOS_DIRETOS` e se precificam pela própria chave.
 *
 * Medido em 2026-09-12, com GET grátis em `www2.tjal.jus.br/sco` (o host é `www2`, não `esaj` —
 * é o mesmo que o `EsajProvider` já usa para a pesquisa processual):
 *
 *  - `abrirCadastro.do` e `abrirDownload.do` respondem `200` e declaram os MESMOS 32 campos do
 *    formulário do TJSP, mais `entity.nuRgDig` (dígito do RG);
 *  - reCAPTCHA v3 no PEDIDO, com chave própria, e NADA na conferência — mesma economia do TJSP:
 *    ~R$ 0,01 de CapSolver na etapa 1, R$ 0,00 na etapa 2;
 *  - 🔴 **não existe `_csrf` em página nenhuma**, e essa é a única diferença de protocolo. O
 *    `SajCertidoesProvider` passou a tratar o token como opcional por causa disto.
 *
 * ⚠️ **`consultarCamposPorModeloSelecionado.do` existe no servidor mas a página não o chama**, e
 * chamá-lo à mão devolve `[null]` para os três modelos. Então `camposPfDoModelo()` fica VAZIO: a
 * obrigatoriedade por modelo será lida do primeiro envio real, não inventada aqui.
 */
abstract class TjalDistribuicaoFonteBase extends SajDistribuicaoDiretaFonteBase
{
    protected function tribunal(): string
    {
        return 'tjal';
    }

    /**
     * O formulário do TJAL tem o ramo PF completo (CPF, RG + dígito, gênero, filiação,
     * nascimento), então a origem SERVE pessoa física e o ramo não se descarta.
     *
     * Quem decide quando ele entra à venda é `advocacia.fontes_pf_liberadas`, como no TJSP: o
     * ramo nasce construído e desligado, e abre quando o primeiro pedido PF medir quais destes
     * campos o tribunal cobra de verdade.
     */
    protected function modeloAceitaPf(): bool
    {
        return true;
    }

    /**
     * O que o TJAL exige de PF — MEDIDO, e pela via mais barata que existe: o envio com o conjunto
     * mínimo foi RECUSADO NA VALIDAÇÃO, sem protocolar nada, e o próprio tribunal listou o que
     * falta (2026-09-12, R$ 0,01 de captcha, nenhum ato jurídico):
     *
     *   "O campo RG deve ser preenchido. O campo Gênero deve ser preenchido.
     *    O campo Nacionalidade deve ser preenchido. O campo Estado Civil deve ser preenchido."
     *
     * 🔴 **`nacionalidade` e `estado_civil` não existem no nosso alvo, e não são dado que a origem
     * devolva** — são fatos civis da pessoa, que só o cliente pode informar. Enquanto o cadastro
     * não os tiver, `aplicavelPara()` recusa o alvo ANTES de cobrar e diz o que falta, em vez de
     * queimar captcha num envio que o tribunal já vai rejeitar.
     *
     * Vale para os três modelos: o TJAL não publica requisitos por modelo
     * (`consultarCamposPorModeloSelecionado.do` responde `[null]`), então não há a divisão
     * completa/mínima que o TJSP tem.
     *
     * @return array<string, bool>
     */
    /**
     * O código do `spwInputSelect` de nacionalidade. O buscador
     * (`jsp/search/searchNacionalidade.jsp`) exige sessão, então o valor é o da convenção da
     * tabela SAJ — a mesma em que o estado civil `1` é "Solteiro", confirmado pelo tribunal ao
     * aceitar aquele campo. Par código+descrição divergente é RECUSADO na validação, sem
     * protocolar, então um valor errado aqui não vira ato.
     */
    protected function codigosNacionalidade(): array
    {
        // A tabela lida do servidor do TJAL (191 de 195) — ver `NacionalidadesTjal`. "brasileiro"
        // fica como sinônimo porque o cadastro pode vir no masculino e o portal só tem a forma
        // feminina para o Brasil.
        return \App\Services\Consultas\SajCertidoes\NacionalidadesTjal::CODIGOS + ['brasileiro' => '1'];
    }

    /** Os 8 do `<select name="entity.estadoCivil.cdEstadoCivil">` de `www2.tjal.jus.br/sco`. */
    protected function codigosEstadoCivil(): array
    {
        return [
            'solteiro' => '1',
            'casado' => '2',
            'concubino' => '3',
            'separado judicialmente' => '4',
            'divorciado' => '5',
            'viuvo' => '6',
            'amasiado' => '7',
            'uniao estavel' => '8',
        ];
    }

    protected function camposPfDoModelo(): array
    {
        return [
            'rg' => true,
            'genero' => true,
            'nacionalidade' => true,
            'nacionalidade_codigo' => true,
            'estado_civil' => true,
        ];
    }
}
