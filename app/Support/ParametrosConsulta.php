<?php

namespace App\Support;

/**
 * O QUE ENDEREÇOU a consulta, em forma de rótulo + valor legível.
 *
 * Fonte única de duas telas que precisam dizer a mesma coisa e não podem divergir:
 *  · o bloco "Consultado com" do card de resultado (`ResultadoDetalhePresenter`);
 *  · o mesmo bloco no modal do "Consultar novamente" (`ConsultaController`), onde ele responde a
 *    uma pergunta diferente e igualmente concreta — *com quais dados isto vai sair de novo?*
 *
 * 🔴 **Nunca sai de `params()`.** Aquele array é o que vai ao provedor e carrega CREDENCIAL
 * (`email`/`senha` do portal do ONR, `login_cpf`/senha do GOV.BR). A fonte da verdade aqui é
 * segura por construção: `advocacia.requisitos_alvo`/`requisitos_pf` e `EscopoConsulta` listam
 * apenas campos de ALVO, e os valores vêm do `_alvo_contexto`, que nunca guardou credencial.
 */
class ParametrosConsulta
{
    /**
     * Campos que endereçam ESTA fonte, na ordem em que o formulário os desenha.
     *
     * Quatro famílias, e faltar qualquer uma deixa a tela contando meia verdade:
     *  · escopo — ONDE consultar (`EscopoConsulta`), que não é requisito de fonte nenhuma mas é
     *    escolha do usuário e muda o resultado (CND Estadual de outra UF, TRT por município);
     *  · requisito de alvo — o que ENDEREÇA a consulta (matrícula, cartório, SQL, CAR…);
     *  · requisito de PF — identidade exigida pela origem (nome, nascimento, filiação);
     *  · grupos alternativos de documento (RG × CIN) — achatados em campos soltos aqui, porque
     *    esta lista só diz QUAIS campos mostrar, nunca a regra de quantos bastam (essa mora em
     *    `AplicabilidadeMatriz::documentoIdentidadeSatisfeito()`). Sem isto, um alvo que só tinha
     *    CIN emitia a certidão e a tela "Consultado com" não mostrava com o quê.
     *
     * `$tipoPessoa` = 'PJ' tira as duas famílias de PF: a CND Federal pede nascimento só ao CPF, e
     * no CNPJ o card acusava "não ficou guardado" num lote do mesmo dia (lote 947, 2026-10-14).
     *
     * @return array<int, string>
     */
    public static function campos(string $fonte, ?string $tipoPessoa = null): array
    {
        $pf = strtoupper((string) $tipoPessoa) !== 'PJ';

        return array_values(array_unique(array_merge(
            EscopoConsulta::campos($fonte),
            (array) config("advocacia.requisitos_alvo.{$fonte}", []),
            $pf ? (array) config("advocacia.requisitos_pf.{$fonte}", []) : [],
            ...($pf ? (array) config("advocacia.requisitos_pf_alternativos.{$fonte}", []) : []),
        )));
    }

    /**
     * Rótulo humano do campo NESTA fonte.
     *
     * 🔴 O rótulo de escopo só vale se o campo VEIO do escopo nesta fonte. `uf` tem os dois
     * sentidos: escopo ("UF da consulta", onde consultar) e identidade PF ("UF domicílio",
     * requisito do MPT). Aplicar o rótulo de escopo sem conferir a origem faria uma fonte que só
     * pede o domicílio anunciar que o usuário escolheu consultar ali.
     */
    public static function rotulo(string $fonte, string $campo): string
    {
        if (in_array($campo, EscopoConsulta::campos($fonte), true)) {
            return EscopoConsulta::rotulo($campo);
        }

        return (string) config("advocacia.rotulos_campos.{$campo}", $campo);
    }

    /**
     * Apresentação do valor — o que o cartório/órgão entende, não o que foi digitado.
     *
     * `imovel_cartorio` é inteiro por contrato (`1` = 1º RI) e sozinho não é endereço de nada;
     * datas vêm ISO do contexto e voltam em d/m/Y, que é como o campo foi preenchido.
     */
    public static function valor(string $campo, string $valor): string
    {
        return match ($campo) {
            'imovel_cartorio' => $valor.'º RI',
            'birthdate', 'rg_expedicao', 'cin_expedicao' => DataBr::parse($valor)?->format('d/m/Y') ?: $valor,
            default => $valor,
        };
    }

    /**
     * Lista pronta para a tela, para UMA fonte e UM contexto de alvo.
     *
     * Campo em branco não vira linha: o vazio aqui não é "não informado", é "não faz parte deste
     * pedido", e uma linha com travessão convidaria o leitor a procurar o que nunca existiu.
     *
     * @param  array<string, mixed>  $contexto  `_alvo_contexto` daquele alvo
     * @return array<int, array{campo: string, label: string, valor: string}>
     */
    public static function daFonte(string $fonte, array $contexto): array
    {
        $lista = [];

        foreach (self::campos($fonte) as $campo) {
            $valor = trim((string) ($contexto[$campo] ?? ''));

            if ($valor === '') {
                continue;
            }

            $lista[] = [
                'campo' => $campo,
                'label' => self::rotulo($fonte, $campo),
                'valor' => self::valor($campo, $valor),
            ];
        }

        return $lista;
    }

    /**
     * O mesmo, para VÁRIAS fontes e VÁRIOS alvos — o formato de que o modal do "Consultar
     * novamente" precisa, porque um lote endereça N alvos de uma vez.
     *
     * Um rótulo com o mesmo valor em todos os alvos aparece com o valor. Divergiu entre alvos, o
     * valor some e sobra a contagem: escrever um dos valores como se valesse para o lote inteiro
     * seria mentir sobre N-1 consultas, e listar todos transformaria o modal numa tabela.
     *
     * @param  array<int, string>  $fontes
     * @param  array<int, array<string, mixed>>  $contextos  um `_alvo_contexto` por alvo
     * @return array<int, array{label: string, valor: string, varia: bool}>
     */
    public static function deLote(array $fontes, array $contextos): array
    {
        /** @var array<string, array<int, string>> $porRotulo */
        $porRotulo = [];

        foreach ($contextos as $contexto) {
            foreach ($fontes as $fonte) {
                foreach (self::daFonte($fonte, (array) $contexto) as $par) {
                    $porRotulo[$par['label']][] = $par['valor'];
                }
            }
        }

        $lista = [];

        foreach ($porRotulo as $label => $valores) {
            $distintos = array_values(array_unique($valores));
            $varia = count($distintos) > 1;

            $lista[] = [
                'label' => $label,
                'valor' => $varia ? count($distintos).' valores — um por alvo' : $distintos[0],
                'varia' => $varia,
            ];
        }

        return $lista;
    }
}
