<?php

namespace App\Services\Consultas\Aplicabilidade;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\PausaProvedor;
use App\Support\Consultas\FontesRetiradas;
use App\Support\Documento;

/**
 * Monta a matriz FONTE × ALVO de um lote — ver `Matriz` para o motivo de a célula ser a unidade.
 *
 * 🔴 Este é o ÚNICO lugar que decide se um par (fonte, alvo) roda. Antes a mesma pergunta era
 * respondida em quatro pontos (`executarFontes`, `precificarFontes`, `reconsultaTudoPorFontes` e o
 * `atualizarCompatibilidade` do JS), cada um com uma regra própria — foi exatamente por isso que
 * as respostas divergiram. Quem precisar da resposta chama aqui; ninguém recalcula.
 */
class AplicabilidadeMatriz
{
    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    /**
     * @param  list<string>  $fontes  chaves selecionadas pelo usuário
     * @param  iterable<array<string, mixed>>  $alvos  alvos já montados (com `tipo`, `id` e, quando houver, `tipo_pessoa`)
     * @param  Modo  $modo  quanto exigir do alvo e a que custo — ver `Modo`
     * @param  list<string>  $conferidas  fontes que quem chama JÁ conferiu no ar e liberadas para a conta. O catálogo decide
     *                                    a liberação por conta pela pessoa logada, e na API não há pessoa (`DocumentosPessoaApi`).
     * @param  bool  $umaVezPorRaiz  matriz e filiais no mesmo pedido levam a fonte da raiz uma vez só ({@see self::umaVezPorRaiz()}).
     *                               O KYC de empresa desliga: cada CNPJ é um KYC inteiro, com preço fechado por CNPJ.
     */
    public function montar(array $fontes, iterable $alvos, Modo $modo = Modo::EXECUCAO, array $conferidas = [], bool $umaVezPorRaiz = true): Matriz
    {
        // Até a lista de fontes já conferidas pode vir de um pedido salvo antes da retirada.
        $fontes = FontesRetiradas::filtrar(array_unique(array_map('strval', $fontes)));
        $disponiveis = array_values(array_unique([...$this->catalogo->chavesDisponiveis(), ...$conferidas]));

        $linhas = [];
        $ordem = [];

        foreach ($alvos as $alvo) {
            $alvo = (array) $alvo;
            // A marca de cartório na cota (`PrecoOnr::condicao`) só nasce no débito, depois da
            // alocação da cota. Vinda de fora, baratearia o cartório sem gastar cota.
            unset($alvo['_cota_onr'], $alvo['_cota_onr_taxa']);
            $chaveAlvo = Matriz::chaveDe($alvo);
            $ordem[] = $chaveAlvo;

            $tipoPessoa = $this->tipoPessoaDe($alvo);
            $exclusoes = [];
            $aplicaveis = [];

            foreach ($fontes as $chave) {
                $motivo = $this->motivoLocal($chave, $alvo, $tipoPessoa, $disponiveis, $modo->avaliaEntrada());
                if ($motivo === null) {
                    $aplicaveis[] = $chave;

                    continue;
                }
                $exclusoes[$chave] = $motivo;
            }

            if ($modo->consultaRede()) {
                // 🔴 Os dois gates abaixo SAEM PARA A REDE (cotação de emolumento no portal do ONR;
                // pedido vigente na origem), por isso rodam num modo só e sobre quem já passou nos
                // testes locais. Perguntar o preço de uma fonte que nem aceita o tipo do alvo seria
                // uma rajada contra um terceiro do qual dependemos para cobrar.
                foreach ($this->catalogo->fontesSemPrecoPara($aplicaveis, $alvo) as $chave => $detalhe) {
                    $exclusoes[$chave] = $this->exclusao(Matriz::SEM_PRECO, (string) $detalhe);
                }
                $aplicaveis = array_values(array_diff($aplicaveis, array_keys($exclusoes)));

                foreach ($this->catalogo->fontesComVendaBloqueada($aplicaveis, $alvo) as $chave => $detalhe) {
                    $exclusoes[$chave] = $this->exclusao(Matriz::VENDA_BLOQUEADA, (string) $detalhe);
                }
                $aplicaveis = array_values(array_diff($aplicaveis, array_keys($exclusoes)));
            }

            $linhas[$chaveAlvo] = [
                'alvo' => $alvo,
                'aplicaveis' => $aplicaveis,
                'exclusoes' => $exclusoes,
            ];
        }

        return new Matriz($fontes, $umaVezPorRaiz ? $this->umaVezPorRaiz($linhas, $fontes) : $linhas, $ordem);
    }

    /**
     * Matriz e filiais no mesmo pedido: a fonte que vale para a raiz fica num estabelecimento só, a matriz
     * ou, sem ela, o primeiro da lista. Vem por último para só excluir a irmã quando há quem rode.
     *
     * @param  array<string, array{alvo: array<string, mixed>, aplicaveis: list<string>, exclusoes: array<string, mixed>}>  $linhas
     * @param  list<string>  $fontes
     * @return array<string, array{alvo: array<string, mixed>, aplicaveis: list<string>, exclusoes: array<string, mixed>}>
     */
    private function umaVezPorRaiz(array $linhas, array $fontes): array
    {
        foreach (array_intersect($fontes, \App\Support\Consultas\FontesDaRaiz::CHAVES) as $fonte) {
            $porRaiz = [];
            foreach ($linhas as $chaveAlvo => $linha) {
                $documento = (string) Documento::normalizar((string) ($linha['alvo']['documento'] ?? $linha['alvo']['cnpj'] ?? ''));
                if (strlen($documento) === 14 && in_array($fonte, $linha['aplicaveis'], true)) {
                    $porRaiz[substr($documento, 0, 8)][$chaveAlvo] = $documento;
                }
            }

            foreach ($porRaiz as $irmaos) {
                $matrizes = array_filter($irmaos, static fn (string $d) => ! \App\Support\Cnpj::ehFilial($d));
                $fica = array_key_first($matrizes) ?? array_key_first($irmaos);

                foreach (array_diff_key($irmaos, [$fica => true]) as $chaveAlvo => $documento) {
                    $linhas[$chaveAlvo]['aplicaveis'] = array_values(array_diff($linhas[$chaveAlvo]['aplicaveis'], [$fonte]));
                    $linhas[$chaveAlvo]['exclusoes'][$fonte] = $this->exclusao(
                        Matriz::COBERTA_PELA_RAIZ,
                        \App\Support\NomeFonte::de($fonte).' vale para a empresa inteira e está sendo consultada em '
                            .\App\Support\Cnpj::formatar($irmaos[$fica]).'.',
                    );
                }
            }
        }

        return $linhas;
    }

    /**
     * Linha da API por tribunal que vende o CAMINHO PRÓPRIO (`certidao_tjms_direta`,
     * `certidao_tjsp_civel_direta`...): a chave direta não tem card, então não está em
     * `chavesDisponiveis()`, e sem isto toda chamada voltava `602` "indisponível" (achado em 24/11/2026,
     * com 9 dessas APIs abertas). Vale a chave comercial à venda, mais `pronta()`, pausa e manutenção da
     * própria direta. A tela não muda: ela valida a seleção contra `chavesDisponiveis()` antes daqui.
     *
     * @param  list<string>  $disponiveis
     */
    private function caminhoProprioAVenda(string $chave, array $disponiveis): bool
    {
        $comercial = array_search($chave, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        if (! is_string($comercial) || ! in_array($comercial, $disponiveis, true)) {
            return false;
        }

        $direta = $this->catalogo->fonteDe($chave);

        return $direta !== null
            && $direta->pronta()
            && ! app(\App\Services\Consultas\FonteRegistry::class)->indisponivel($chave)
            && ! CatalogoFontesAvulsas::emManutencao($chave);
    }

    /**
     * Motivos que se resolvem sem sair da máquina, na ordem em que fazem a melhor mensagem: a
     * fonte fora do ar não é culpa do alvo, o tipo errado não é culpa do dado faltando.
     *
     * @param  array<string, mixed>  $alvo
     * @param  list<string>  $disponiveis
     * @return array{motivo: string, detalhe: string, campos: list<string>}|null
     */
    private function motivoLocal(
        string $chave,
        array $alvo,
        string $tipoPessoa,
        array $disponiveis,
        bool $exigirEntradaCompleta,
    ): ?array {
        $nome = \App\Support\NomeFonte::de($chave);

        if (PausaProvedor::alguma() && ($fonte = $this->catalogo->fonteDe($chave))) {
            $efetiva = app(\App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva($fonte, $alvo);
            if (PausaProvedor::ativa($efetiva->provider())) {
                return $this->exclusao(Matriz::INDISPONIVEL, PausaProvedor::MOTIVO);
            }
        }

        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE) {
            if (! \App\Support\Consultas\CndEstadualAdministrativa::permitida()
                || ! in_array($chave, $disponiveis, true)) {
                return $this->exclusao(Matriz::INDISPONIVEL, 'Consulta própria disponível somente para administradores.');
            }
            if (trim((string) ($alvo['uf'] ?? '')) === '') {
                return $this->exclusao(Matriz::FALTA_DADO, 'Informe a UF da CND Estadual, própria.', ['uf']);
            }
            $propria = app(\App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva(
                new \App\Services\Consultas\Fontes\CndEstadualPropriaFonte, $alvo,
            );
            if (! $propria->pronta() || ! in_array($tipoPessoa, $propria->aceitaPessoa(), true)
                || ! $propria->aplicavelPara($alvo)) {
                return $this->exclusao(Matriz::INDISPONIVEL,
                    'CND estadual própria da UF indisponível ou fora do escopo homologado. Nenhuma emissão ou fallback pago.',
                );
            }
        }

        $estadualPropria = $chave === 'cnd_estadual' && ($alvo['canal'] ?? '') === 'api';
        if ($estadualPropria) {
            $propria = app(\App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva(
                new \App\Services\Consultas\Fontes\CndEstadualFonte, $alvo,
            );
            if (! $propria->pronta() || ! in_array($tipoPessoa, $propria->aceitaPessoa(), true)
                || ! $propria->aplicavelPara($alvo)) {
                return $this->exclusao(Matriz::INDISPONIVEL,
                    $propria instanceof \App\Services\Consultas\Fontes\CndEstadualApiIndisponivelFonte
                        ? $propria->motivoIndisponivel($alvo)
                        : 'CND estadual própria da UF está em manutenção ou fora do escopo homologado. Nenhum pedido, cobrança ou fallback pago.',
                );
            }
        }

        // Fonte que só existe dentro de um produto composto (CEAT Digital por TRT da busca nacional):
        // sem linha no catálogo, quem responde é ela mesma. Ver `Contracts\FonteForaDoCatalogo`.
        $foraDoCatalogo = $this->catalogo->fonteDe($chave);
        if ($foraDoCatalogo instanceof \App\Services\Consultas\Contracts\FonteForaDoCatalogo) {
            if (! $foraDoCatalogo->pronta()) {
                return $this->exclusao(Matriz::INDISPONIVEL, $nome.' está indisponível no momento e não será consultada.');
            }
            if ($tipoPessoa !== '' && ! in_array($tipoPessoa, $foraDoCatalogo->aceitaPessoa(), true)) {
                return $this->exclusao(Matriz::INCOMPATIVEL_TIPO, $nome.' não aceita '.($tipoPessoa === 'PF' ? 'CPF' : 'CNPJ').'.');
            }
            if (! $foraDoCatalogo->aplicavelPara($alvo)) {
                return $this->exclusao(Matriz::INDISPONIVEL, method_exists($foraDoCatalogo, 'motivoIndisponivel')
                    ? (string) $foraDoCatalogo->motivoIndisponivel($alvo)
                    : $nome.' não se aplica a este alvo.');
            }

            return null;
        }

        if (! $estadualPropria && ! in_array($chave, $disponiveis, true) && ! $this->caminhoProprioAVenda($chave, $disponiveis)) {
            return $this->exclusao(
                Matriz::INDISPONIVEL,
                $nome.' está indisponível no momento e não será consultada.',
            );
        }

        if (! $estadualPropria && $tipoPessoa !== '' && ! $this->catalogo->aceitaTipo($chave, $tipoPessoa)) {
            $documento = $tipoPessoa === 'PF' ? 'CPF' : 'CNPJ';

            return $this->exclusao(
                Matriz::INCOMPATIVEL_TIPO,
                $nome.' não aceita '.$documento.'.',
            );
        }

        // Recusa que a FONTE já tem pronta, e que por isso vem ANTES de `requisitos_alvo`.
        //
        // 🔴 A ordem é o conteúdo deste bloco. "Falta o campo X" só é verdade quando X é do
        // usuário; quando é um campo que a PLATAFORMA deriva — o `imovel_cartorio` das duas do RI
        // Digital, que o `ResolvedorEnderecoImovel` decide a partir de CNS, CNM ou cidade única —,
        // a frase culpa o cliente por trabalho nosso e joga fora o motivo exato (CNS desconhecido,
        // serventia sem número, município com oito serventias) junto com a lista de candidatos que
        // ele copiaria para acertar. Quem tem a resposta melhor fala primeiro.
        //
        // O DINHEIRO é idêntico nos dois caminhos: as duas são exclusões de célula, que não rodam e
        // não cobram. Esta troca não move um centavo — move o que o cliente lê no lugar do
        // documento. Ver `Contracts\FonteRecusaDefinitiva`, que também não custa nada nem fala com
        // origem, igual ao `FonteCoberturaAlvo` logo abaixo.
        $fonte = $this->catalogo->fonteDe($chave);
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteRecusaDefinitiva
            && ($recusa = $fonte->recusaDefinitiva($alvo)) !== null) {
            return $this->exclusao(Matriz::FORA_DE_COBERTURA, $recusa);
        }

        $faltantes = $exigirEntradaCompleta ? $this->camposFaltantes($chave, $alvo, $tipoPessoa) : [];
        if ($faltantes !== []) {
            return $this->exclusao(
                Matriz::FALTA_DADO,
                $nome.' precisa de: '.$this->rotular($faltantes).'.',
                $faltantes,
            );
        }

        // Cobertura por alvo — de graça e em TODOS os modos, preview inclusive: a fonte responde
        // com o que o alvo já carrega, sem chamada externa. Fica por último porque é o motivo mais
        // específico dos quatro: dizer "Maceió não entra" antes de "não aceita CPF" descreveria o
        // caso raro e esconderia o comum. Ver `Contracts\FonteCoberturaAlvo`.
        // (`$fonte` já foi resolvido acima, no gate de `FonteRecusaDefinitiva`.)
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteCoberturaAlvo
            && ($motivo = $fonte->foraDeCobertura($alvo)) !== null) {
            return $this->exclusao(Matriz::FORA_DE_COBERTURA, $motivo);
        }

        return null;
    }

    /**
     * Campos que ESTA fonte exige e ESTE alvo não tem.
     *
     * `requisitos_pf` só vale para alvo PF (são dados de identidade da pessoa); `requisitos_alvo`
     * endereça o BEM ou o período (matrícula, CAR, SQL, ano) e vale para os dois tipos.
     *
     * Campo ausente conta como faltando, igual a campo vazio — na `OFERTA` o alvo é o contexto
     * PERSISTIDO do lote, e o que não foi gravado é exatamente o que não temos. Quem não tem
     * resposta para dar sobre entrada é o `PREVIEW`, e ele não chega aqui: `Modo::avaliaEntrada()`
     * o dispensa antes, porque o contexto de preço não carrega identidade PF de propósito
     * (minimização, LGPD art. 6º III) e julgar essa ausência faria o preview mostrar MENOS do que
     * o débito cobra.
     *
     * @param  array<string, mixed>  $alvo
     * @return list<string>
     */
    private function camposFaltantes(string $chave, array $alvo, string $tipoPessoa): array
    {
        // Bem endereçado por outro caminho completo (`requisitos_alvo_alternativos`): a lista normal fica satisfeita.
        $alternativos = (array) config("advocacia.requisitos_alvo_alternativos.{$chave}", []);
        $grupoCompleto = array_filter($alternativos, fn ($grupo) => array_filter((array) $grupo,
            fn (string $campo) => trim((string) ($alvo[$campo] ?? '')) === '') === []);
        $requisitos = $grupoCompleto !== [] ? [] : $this->catalogo->requisitosAlvoDe($chave);
        if ($tipoPessoa === 'PF') {
            $requisitos = array_merge($requisitos, $this->catalogo->requisitosPfDe($chave));
        }

        $faltantes = array_values(array_filter(
            array_unique($requisitos),
            fn (string $campo) => trim((string) ($alvo[$campo] ?? '')) === '',
        ));

        if ($tipoPessoa === 'PF' && ! $this->documentoIdentidadeSatisfeito($chave, $alvo)) {
            $faltantes[] = 'documento_identidade_pf';
        }

        return $faltantes;
    }

    /**
     * OR exclusivo entre grupos de campos (RG × CIN) que `requisitos_pf`, sendo uma lista única
     * (E), não consegue expressar — ver `requisitos_pf_alternativos` em `config/advocacia.php`.
     *
     * Fonte sem grupo configurado não ganha exigência nenhuma (`true` = satisfeito, igual a antes
     * desta trava existir). Satisfeito quando PELO MENOS UM grupo tem TODOS os seus campos
     * preenchidos.
     */
    private function documentoIdentidadeSatisfeito(string $chave, array $alvo): bool
    {
        $grupos = $this->catalogo->requisitosPfAlternativosDe($chave);
        if ($grupos === []) {
            return true;
        }

        foreach ($grupos as $grupo) {
            $completo = true;
            foreach ((array) $grupo as $campo) {
                if (trim((string) ($alvo[$campo] ?? '')) === '') {
                    $completo = false;

                    break;
                }
            }
            if ($completo) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nomeia o campo como ele aparece NA TELA: a chave crua (`imovel_matricula`) não existe em
     * nenhum rótulo visível, e o usuário lia o motivo sem saber onde clicar.
     *
     * @param  list<string>  $campos
     */
    private function rotular(array $campos): string
    {
        return implode(', ', array_map(
            fn (string $campo) => (string) config("advocacia.rotulos_campos.{$campo}", $campo),
            $campos,
        ));
    }

    /**
     * Tipo do alvo. O `tipo_pessoa` já vem montado no fluxo de execução; a reconsulta monta alvo
     * só com `documento`, então o comprimento decide — mesmo fallback do `ProcessarConsultaJob`.
     *
     * @param  array<string, mixed>  $alvo
     */
    private function tipoPessoaDe(array $alvo): string
    {
        $informado = strtoupper(trim((string) ($alvo['tipo_pessoa'] ?? '')));
        if ($informado === 'PF' || $informado === 'PJ') {
            return $informado;
        }

        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
        if (strlen((string) $documento) === 11) {
            return 'PF';
        }

        return strlen((string) $documento) === 14 ? 'PJ' : '';
    }

    /**
     * @param  list<string>  $campos
     * @return array{motivo: string, detalhe: string, campos: list<string>}
     */
    private function exclusao(string $motivo, string $detalhe, array $campos = []): array
    {
        return ['motivo' => $motivo, 'detalhe' => $detalhe, 'campos' => $campos];
    }
}
