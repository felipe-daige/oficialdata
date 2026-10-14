<?php

namespace App\Support;

/**
 * Onde a consulta é feita — a UF e o município que o USUÁRIO escolheu, e não os que o cadastro do
 * alvo por acaso tem.
 *
 * 🔴 Por que existe: a UF vinha exclusivamente do cadastro (`participantes.uf` / `clientes.uf`) e
 * não havia como mudá-la. Isso trata "onde a empresa é" e "onde eu quero consultar" como a mesma
 * coisa, e elas não são:
 *
 * - Uma empresa de SP não conseguia pedir a CND Estadual do RJ, embora ela opere lá — cenário
 *   normal de due diligence, em que a contraparte fatura onde não é sede.
 * - As certidões de TJ estadual gateiam por UF (`aplicavelPara`), então a certidão do TJRJ era
 *   inalcançável para qualquer alvo que não fosse fluminense — inclusive quando o processo que se
 *   quer certificar corre no Rio.
 * - O CEAT muda de TRT conforme o MUNICÍPIO (capital paulista é TRT2, interior é TRT15).
 *
 * O campo continua opcional: em branco, vale o cadastro, e nada do que já funcionava muda. Quem
 * escolhe, manda — ver `ConsultaController::executarFontes` (`montarAlvo`).
 */
final class EscopoConsulta
{
    /** Chave do campo de UF no `dados_pf` do lote (o mesmo nome que as fontes leem no alvo). */
    public const CAMPO_UF = 'uf';

    public const CAMPO_MUNICIPIO = 'municipio';

    /**
     * A COMARCA do tribunal, que não é o município do alvo nem se deixa deduzir dele: uma comarca
     * cobre vários municípios, e a certidão do TJMG vale só para a que foi pedida.
     *
     * 🔴 Campo próprio, e não `municipio` reaproveitado, porque os dois convivem no mesmo alvo com
     * valores DIFERENTES: a CND Municipal quer a cidade da sede (853 possíveis em MG), e o TJMG
     * quer uma das 298 comarcas — que é outra cidade sempre que o alvo não mora numa sede.
     * Sobrepor os dois faria escolher a comarca trocar o slug da CND, e a CND cobra.
     */
    public const CAMPO_COMARCA = 'comarca';

    /**
     * Todo campo de escopo que existe, na ORDEM em que a tela os desenha (a UF dá sentido ao
     * município; a comarca é a escolha mais fina e vem por último).
     *
     * Existe porque o par `[uf, municipio]` estava escrito à mão em quatro lugares — os dois
     * montadores de alvo da API pública, o preview de preço e o `camposDe` daqui. Campo de escopo
     * novo que não entre em TODOS não chega ao alvo: o preview cotaria sem ele e divergiria do
     * débito, que é o defeito que `contextoDePreco` existe para impedir.
     *
     * @var list<string>
     */
    public const TODOS = [self::CAMPO_UF, self::CAMPO_MUNICIPIO, self::CAMPO_COMARCA];

    /**
     * Fontes com escopo cujo lugar é o DOMICÍLIO FISCAL do contribuinte: o cadastro estadual (SINTEGRA)
     * e as certidões de débito do estado e do município.
     *
     * Consultá-las fora da sede é possível (IE em outro estado), mas raro e sempre de propósito. Por
     * isso o "Consultar novamente" só repete o lugar de um lote que tinha fonte de tribunal ou de
     * registro: quando as únicas fontes com lugar eram estas, o lugar diferente da sede foi erro —
     * medido em 90 dias até 2026-10-14, os 3 lotes fora da sede com tribunal eram escolha, e o único
     * só com estas (930) levou a cidade da empresa do PRÓPRIO usuário a um CNPJ de outro estado.
     *
     * @var list<string>
     */
    public const DOMICILIO_FISCAL = ['sintegra', 'cnd_estadual', 'cnd_municipal'];

    /**
     * Chave, no ALVO, da lista de campos de escopo que o USUÁRIO escolheu — os demais vieram do
     * cadastro.
     *
     * 🔴 Existe porque a precedência "escolha vence cadastro" acontecia no controller e morria no
     * job. Todo lote de CNPJ roda o cadastral grátis como primeira fonte, e ele reescrevia `uf` e
     * `municipio` com o endereço da Receita sem saber de onde os valores tinham vindo: o alvo
     * chegava ao job como "Niterói/RJ" escolhido, e a certidão do TJRJ saía na comarca da sede.
     * Numa fonte POR COMARCA isso é entrega errada, e cobrada. O teste do controller não pegava:
     * ele captura o alvo no despacho, antes do job rodar (`EscopoEscolhidoSobreviveReceitaTest`).
     */
    public const CHAVE_ESCOLHIDOS = '_escopo_escolhido';

    /**
     * Os campos de escopo que ESTA entrada preencheu — é o que se grava em
     * {@see self::CHAVE_ESCOLHIDOS}. Em branco não conta: em branco vale o cadastro.
     *
     * 🔴 Valor IGUAL ao do cadastro também não conta: é a sugestão que a tela pré-preenche, e não
     * uma escolha. Contá-lo tirava da Receita o poder de corrigir a sede dentro do job — empresa que
     * mudou de estado seguia consultando CND Estadual e SINTEGRA na UF antiga do cadastro local
     * (lote 930, 2026-10-14). Quem de fato escolheu o mesmo lugar do cadastro perde só o caso em que
     * a Receita discorda dele, e aí a sede oficial é a leitura certa.
     *
     * @param  array<string, mixed>  $entrada  o que o usuário mandou (`dados_pf` da tela, payload da API)
     * @param  array<string, mixed>  $cadastro  `uf`/`municipio` do cadastro do alvo, quando a tela os sugeriu
     * @return list<string>
     */
    public static function escolhidos(array $entrada, array $cadastro = []): array
    {
        return array_values(array_filter(
            self::TODOS,
            fn (string $campo) => is_scalar($entrada[$campo] ?? null)
                && trim((string) $entrada[$campo]) !== ''
                && ! self::igualAoCadastro($campo, (string) $entrada[$campo], $cadastro[$campo] ?? null),
        ));
    }

    private static function igualAoCadastro(string $campo, string $valor, mixed $cadastro): bool
    {
        if (! is_scalar($cadastro) || trim((string) $cadastro) === '') {
            return false;
        }

        return $campo === self::CAMPO_MUNICIPIO
            ? MunicipiosIbge::mesmoNome($valor, (string) $cadastro)
            : strtoupper(trim($valor)) === strtoupper(trim((string) $cadastro));
    }

    /** O usuário escolheu este campo de escopo para este alvo? */
    public static function foiEscolhido(array $alvo, string $campo): bool
    {
        return in_array($campo, (array) ($alvo[self::CHAVE_ESCOLHIDOS] ?? []), true);
    }

    /**
     * A UF é PARÂMETRO desta fonte: decide o endpoint (`sefaz/{uf}/certidao-debitos`), a regional
     * que emite (PRT do MPT) ou se a fonte roda (TJ estadual).
     */
    public static function usaUf(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_por_uf', []), true);
    }

    /**
     * Fontes que NÃO RODAM sem município, e em quais UFs — lista vazia é "em qualquer UF".
     *
     * O resto de `fontes_por_municipio` usa o município como refinamento (comarca sugerida) e segue
     * opcional. Estas não: a CND Municipal é emitida pela prefeitura, e a CEAT de SP precisa dele
     * para separar TRT2 de TRT15. Em branco a fonte fica "não se aplica" — foi o lote 748
     * (2026-09-24), CPF sem município no cadastro. A tela trava o Executar até o campo ser escolhido.
     *
     * @var array<string, list<string>>
     */
    public const MUNICIPIO_OBRIGATORIO = [
        'cnd_municipal' => [],
        'ceat_trt' => ['SP'],
        'ceat_trt_digital' => ['SP'],
    ];

    /**
     * UFs em que esta fonte exige o município (`[]` = todas), ou `null` quando nunca exige.
     *
     * @return list<string>|null
     */
    public static function municipioObrigatorioEm(string $chave): ?array
    {
        return self::MUNICIPIO_OBRIGATORIO[$chave] ?? null;
    }

    /** O município também é parâmetro (slug da CND Municipal, regional do TRT). */
    public static function usaMunicipio(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_por_municipio', []), true);
    }

    /**
     * A comarca é parâmetro: o TJMG emite a certidão POR COMARCA, e o próprio documento diz que
     * ela *"abrange os processos apenas da comarca pesquisada"*. Sem escolher, resta a sugestão
     * pelo município da sede — que só acerta quando o município É sede de comarca.
     */
    public static function usaComarca(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_por_comarca', []), true);
    }

    /**
     * Campos de escopo que ESTA fonte honra, na ordem em que a tela os desenha (UF antes do
     * município: a UF é que dá sentido à lista de municípios).
     *
     * @return list<string>
     */
    public static function campos(string $chave): array
    {
        $campos = [];
        if (self::usaUf($chave)) {
            $campos[] = self::CAMPO_UF;
        }
        if (self::usaMunicipio($chave)) {
            $campos[] = self::CAMPO_MUNICIPIO;
        }
        if (self::usaComarca($chave)) {
            $campos[] = self::CAMPO_COMARCA;
        }

        return $campos;
    }

    /**
     * Rótulo do campo de escopo — "UF da consulta", não "UF domicílio".
     *
     * 🔴 O mesmo `uf` significa duas coisas no produto: escopo (ONDE consultar, escolha do usuário)
     * e identidade PF (domicílio do CPF, requisito do MPT). `advocacia.rotulos_campos` guarda o
     * segundo sentido, e usá-lo para nomear o escopo faria a ficha de parâmetros do resultado
     * chamar de "domicílio" a UF que o usuário trocou justamente para consultar FORA do domicílio.
     * `municipio` sequer tem entrada lá — sairia a chave crua.
     *
     * Os textos são os do formulário (`CAMPOS_ALVO` em `public/js/consulta-fontes.js`): quem
     * preenche e quem confere depois leem a mesma palavra.
     */
    public static function rotulo(string $campo): ?string
    {
        return match ($campo) {
            self::CAMPO_UF => 'UF da consulta',
            self::CAMPO_MUNICIPIO => 'Município da consulta',
            self::CAMPO_COMARCA => 'Comarca do TJMG',
            default => null,
        };
    }

    /**
     * União dos campos de escopo de um conjunto de fontes marcadas — é o que decide se a tela
     * mostra o bloco "Onde consultar" no card do alvo.
     *
     * @param  iterable<string>  $chaves
     * @return list<string>
     */
    public static function camposDe(iterable $chaves): array
    {
        $out = [];
        foreach ($chaves as $chave) {
            foreach (self::campos((string) $chave) as $campo) {
                if (! in_array($campo, $out, true)) {
                    $out[] = $campo;
                }
            }
        }

        // Ordem estável (a de TODOS), independente da ordem em que as fontes foram marcadas.
        return array_values(array_filter(
            self::TODOS,
            static fn (string $campo) => in_array($campo, $out, true),
        ));
    }

    /**
     * Resolve o valor final de um campo de escopo: a escolha explícita do usuário vence o
     * cadastro, e o cadastro é o default de quem não escolheu nada.
     *
     * 🔴 Esta precedência é o coração da mudança. Antes era o inverso (`cadastro ?: escolha`), e
     * por isso o seletor não teria efeito nenhum em PJ — todo participante consultado já tem UF de
     * cadastro, gravada pela consulta cadastral grátis.
     */
    public static function resolver(?string $escolhido, ?string $cadastro, bool $maiuscula = false): ?string
    {
        $valor = trim((string) $escolhido) ?: trim((string) $cadastro);
        $valor = $maiuscula ? strtoupper($valor) : $valor;

        return $valor !== '' ? $valor : null;
    }
}
