<?php

namespace App\Services\Consultas\Cartorio;

use App\Support\Uf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cotação do emolumento no RI Digital do ONR, pela página PÚBLICA de taxas (sem login, sem custo).
 *
 * Por que isto existe: o emolumento é fixado por lei estadual e varia por MUNICÍPIO (ISS), então
 * não cabe num preço fixo por fonte. Sem cotar antes, vender a preço de tabela come a margem — o
 * smoke de 2026-08-11 cobrou **R$ 23,08** onde a tabela consultada dizia R$ 22,67.
 *
 * ✅ Validado em 2026-08-11: a cascata devolveu exatamente 23,08 para o 1º RI de Taquaritinga/SP —
 * o mesmo valor que o portal debitou do nosso saldo no pedido `VM030132758`.
 *
 * A página é ASP.NET WebForms: cada passo é um postback que carrega `__VIEWSTATE` do anterior.
 * A cascata é serviço → estado → cidade → cartório → botão Consultar, e **não há atalho**: pular um
 * passo devolve a página sem o dropdown seguinte.
 *
 * 🔴 Nunca chute o preço quando a cotação falhar. Devolver um default faria a fonte protocolar um
 * pedido cujo emolumento sai do NOSSO saldo por um valor que ninguém conferiu — e não há estorno
 * depois do ato. Falhar deixa a fonte indisponível, que é o único desfecho sem prejuízo.
 */
class CotacaoRiDigital
{
    private const URL = 'https://ridigital.org.br/ConsultaTaxas/frmConsultaTaxas.aspx';

    /** Valores do dropdown `ddlServicos` (colados da página em 2026-08-11). */
    public const SERVICO_VISUALIZACAO = '3';

    public const SERVICO_CERTIDAO = '1';

    /** Os serviços cuja cobertura é medida e cacheada separadamente (ver `municipios()`). */
    public const SERVICOS_MEDIDOS = [self::SERVICO_VISUALIZACAO, self::SERVICO_CERTIDAO];

    /** Campos que o WebForms exige de volta em cada postback. */
    private const CAMPOS_ESTADO = ['__VIEWSTATE', '__VIEWSTATEGENERATOR', '__EVENTVALIDATION'];

    /**
     * Chave da lista de municípios no cache. Pública porque quem SEMEIA (testes) e quem invalida
     * (`onr:medir-cobertura`) precisam da mesma forma — a chave já mudou uma vez, ao passar a
     * distinguir serviço, e as cópias soltas nos testes só apareceram quando quebraram.
     */
    public static function chaveCacheMunicipios(string $uf, string $servico = self::SERVICO_VISUALIZACAO): string
    {
        return 'ridigital:municipios:'.$servico.':'.strtoupper(trim($uf));
    }

    /**
     * Chave do rol de cartórios de UM município. Mesma razão de ser pública que a de municípios:
     * teste semeia, comando invalida, e chave copiada à mão diverge em silêncio.
     */
    public static function chaveCacheCartorios(
        string $uf,
        string $municipio,
        string $servico = self::SERVICO_VISUALIZACAO,
    ): string {
        return 'ridigital:cartorios:'.$servico.':'.strtoupper(trim($uf)).':'.mb_strtoupper(trim($municipio));
    }

    /**
     * Os cartórios de UM município, com o ORDINAL que o `matric/pedido` recebe em `cartorio`.
     *
     * 🔴 Existe para o campo "Cartório (nº do RI)" parar de ser caixa de número às cegas. O
     * `imovel_cartorio` é o único dos quatro campos do imóvel sem lista: UF é select, município é
     * autocomplete desde que "Taquatiringa" saiu no lote 302, e o cartório continuava sendo um
     * inteiro de 1 a 999 que o usuário adivinhava. Errar aqui não devolve erro — devolve a
     * matrícula de OUTRO cartório, paga com emolumento que não estorna.
     *
     * 🔴 **Por que daqui e não da `cnj/serventias-extrajud-lista`:** a CNJ custa R$ 0,20 por
     * chamada, devolve `cns` + `denominacao` em TEXTO (mapear no ordinal é heurística) e tem a
     * grafia de `municipio` como incógnita paga. Este dropdown é a própria origem do número, sai
     * da página pública sem login e sem custo. O veredito está em
     * `docs/provedores/infosimples/README.md` §4.9 desde 2026-08-15 — o que faltava era expor.
     *
     * Não é cotação: nenhum `btnConsultar`, nenhum preço, nenhum custo. É leitura de dropdown, e
     * são 3 postbacks (serviço → estado → cidade) contra os 5 da cotação.
     *
     * @return list<array{numero:int, rotulo:string}> na ordem da página
     */
    public function cartorios(
        string $uf,
        string $municipio,
        string $servico = self::SERVICO_VISUALIZACAO,
    ): array {
        $chave = self::chaveCacheCartorios($uf, $municipio, $servico);
        $ttl = (int) config('consultas.registradores.cotacao_cache_horas', 168);

        $cacheada = Cache::get($chave);
        if (is_array($cacheada)) {
            return $cacheada;
        }

        try {
            $lista = $this->buscarCartorios($uf, $municipio, $servico);
        } catch (\Throwable $e) {
            Log::warning('CotacaoRiDigital: falha ao listar cartórios do município', [
                'uf' => $uf, 'municipio' => $municipio, 'servico' => $servico, 'erro' => $e->getMessage(),
            ]);

            $lista = [];
        }

        // Mesma regra da lista de municípios, pelo mesmo motivo: portal fora do ar por 3 minutos
        // não pode deixar o campo sem lista até a semana que vem. Vazio vive 15 minutos.
        Cache::put($chave, $lista, $lista === [] ? now()->addMinutes(15) : now()->addHours($ttl));

        return $lista;
    }

    /** @return list<array{numero:int, rotulo:string}> */
    private function buscarCartorios(string $uf, string $municipio, string $servico): array
    {
        $html = $this->postback($this->get(), 'ddlServicos', ['ddlServicos' => $servico]);

        $estado = $this->opcaoPorTexto($html, 'ddlEstado', $this->nomeDoEstado($uf));
        if ($estado === null) {
            return [];
        }

        $base = ['ddlServicos' => $servico, 'ddlEstado' => $estado];
        $html = $this->postback($html, 'ddlEstado', $base);

        $cidade = $this->opcaoPorTexto($html, 'ddlCidade', $municipio);
        if ($cidade === null) {
            return [];
        }

        $html = $this->postback($html, 'ddlCidade', $base + ['ddlCidade' => $cidade]);

        $saida = [];
        foreach ($this->opcoes($html, 'ddlCartorio') as $texto) {
            // MESMO regex do `opcaoCartorio()`: "01º RI - TAQUARITINGA - SP" → 1. Divergir dos dois
            // lados faria a tela oferecer um número que a cascata da cotação não reencontraria.
            if (preg_match('/^\s*0*(\d+)\s*º/u', $texto, $m) !== 1) {
                continue;
            }

            $numero = (int) $m[1];
            if ($numero < 1) {
                continue;
            }

            $saida[] = ['numero' => $numero, 'rotulo' => trim($texto)];
        }

        return $saida;
    }

    /**
     * Emolumento em reais, ou `null` quando não foi possível cotar com segurança.
     *
     * Atalho para quem só quer o preço — a cotação inteira (com o prazo publicado) sai em
     * {@see cotar1Vez()}, e as duas chamadas compartilham a MESMA entrada de cache.
     */
    public function emolumento(
        string $uf,
        string $municipio,
        int $cartorio,
        string $servico = self::SERVICO_VISUALIZACAO,
        ?string $tipo = null,
    ): ?float {
        return $this->cotacao($uf, $municipio, $cartorio, $servico, $tipo)['valor'] ?? null;
    }

    /**
     * Prazo PUBLICADO pela origem para este tipo neste cartório, como está na tabela
     * (`4 HORA(S) ÚTIL(EIS)`, `5 DIA(S) ÚTIL(EIS)`), ou `null` quando a linha não traz prazo.
     *
     * Sai da MESMA linha e da MESMA cascata do preço: pedir os dois não custa requisição extra.
     */
    public function prazoTexto(
        string $uf,
        string $municipio,
        int $cartorio,
        string $servico = self::SERVICO_VISUALIZACAO,
        ?string $tipo = null,
    ): ?string {
        return $this->cotacao($uf, $municipio, $cartorio, $servico, $tipo)['prazo'] ?? null;
    }

    /**
     * Valor + prazo publicado, ou `null` quando não foi possível cotar com segurança.
     *
     * O cache é longo de propósito: a tabela é fixada por lei e muda no máximo uma vez por ano, e
     * cada cotação custa 5 requisições à origem. Uma consulta a mais por dia por cartório não
     * justifica bater 5× na página pública a cada pedido.
     *
     * 🔴 A entrada guarda o PAR. Antes guardava só o float, e ler o prazo depois refaria a cascata
     * inteira (5 postbacks) a cada pedido — a mesma tabela, buscada duas vezes, para duas colunas
     * da mesma linha.
     *
     * @return array{valor: float, prazo: ?string}|null
     */
    public function cotacao(
        string $uf,
        string $municipio,
        int $cartorio,
        string $servico = self::SERVICO_VISUALIZACAO,
        ?string $tipo = null,
    ): ?array {
        $chave = self::chaveCacheTaxa($uf, $municipio, $cartorio, $servico, $tipo);

        $ttl = (int) config('consultas.registradores.cotacao_cache_horas', 168);

        // Curto-circuito: município que não está no cadastro do ONR não precisa da cascata para ser
        // recusado. Sem isto, um nome digitado errado custava ~4,6 s de postbacks até falhar no 3º
        // passo — com o usuário parado esperando um erro cujo desfecho já era conhecido. A lista
        // vem do mesmo cache que alimenta o autocomplete, então na prática já está quente.
        // Lista vazia = portal fora do ar; aí não afirmamos nada e a cascata segue normal.
        //
        // 🔴 A lista é a DO SERVIÇO cotado. Com o default (visualização), a certidão de inteiro teor
        // era recusada aqui nos 257 municípios que só ela atende — em Macapá, contra uma lista de um
        // item só — e nem chegava a cotar: sem preço, o gate deixava a fonte insendável justamente
        // onde ela é a única que funciona.
        $conhecidos = $this->municipios($uf, $servico);
        if ($conhecidos !== [] && ! $this->reconhece($conhecidos, $municipio)) {
            return null;
        }

        $cotacao = Cache::remember($chave, now()->addHours($ttl), function () use ($uf, $municipio, $cartorio, $servico, $tipo) {
            try {
                return $this->cotar($uf, $municipio, $cartorio, $servico, $tipo) ?? false;
            } catch (\Throwable $e) {
                Log::warning('CotacaoRiDigital: falha ao cotar', [
                    'uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio,
                    'erro' => $e->getMessage(),
                ]);

                return false;
            }
        });

        // `false` é o "não consegui" memoizado — sem ele, cartório problemático refaz 5 requisições
        // a cada pedido. Mas o cache negativo é CURTO: uma indisponibilidade de minutos não pode
        // deixar a fonte fora do ar por uma semana.
        if (! is_array($cotacao) || ! isset($cotacao['valor'])) {
            Cache::put($chave, false, now()->addMinutes(15));

            return null;
        }

        return ['valor' => (float) $cotacao['valor'], 'prazo' => $cotacao['prazo'] ?? null];
    }

    private static function chaveCacheTaxa(string $uf, string $municipio, int $cartorio, string $servico, ?string $tipo): string
    {
        return sprintf(
            // `v2` porque o payload deixou de ser float: sem a versão, a semana de cache já gravada
            // devolveria número onde o código passou a esperar array.
            'ridigital:taxa:v2:%s:%s:%s:%d%s',
            $servico,
            strtoupper(trim($uf)),
            \Illuminate\Support\Str::slug($municipio),
            $cartorio,
            $tipo === null ? '' : ':'.\Illuminate\Support\Str::slug($tipo),
        );
    }

    /**
     * Se {@see cotacao()} responderia SEM ir à origem — taxa e lista de municípios já em cache.
     *
     * Para quem renderiza tela: cotar a frio custa ~1,6 s por cartório e serviço (medido em
     * 2026-09-24), e uma prévia com 5 cartórios travaria a página 15 s. A tela pergunta isto
     * antes; o que não está quente vai para a fila (`CotarMatriculasPreviaJob`).
     */
    public function jaCotado(string $uf, string $municipio, int $cartorio, string $servico, ?string $tipo = null): bool
    {
        $taxa = Cache::get(self::chaveCacheTaxa($uf, $municipio, $cartorio, $servico, $tipo));

        return is_array($taxa) && isset($taxa['valor'])
            && is_array(Cache::get(self::chaveCacheMunicipios($uf, $servico)));
    }

    /**
     * A lista de {@see cartorios()} se já estiver em cache; `null` quando ainda não foi buscada.
     * Não vai à origem.
     *
     * @return list<array{numero:int, rotulo:string}>|null
     */
    public function cartoriosEmCache(string $uf, string $municipio, string $servico = self::SERVICO_VISUALIZACAO): ?array
    {
        $lista = Cache::get(self::chaveCacheCartorios($uf, $municipio, $servico));

        return is_array($lista) ? $lista : null;
    }

    /**
     * Municípios que o portal reconhece nesta UF PARA ESTE SERVIÇO, como aparecem no dropdown
     * (capitais com o sufixo " - CAPITAL" removido, que é como o usuário escreve).
     *
     * Serve para o erro de digitação morrer NA TELA: sem isto, "Taquatiringa" só era descoberto
     * lá no fim da cascata, depois de a venda já ter acontecido. Custa 2 requisições e vale o
     * mesmo cache longo da taxa — a lista de comarcas muda menos que a tabela de emolumentos.
     *
     * 🔴 A lista MUDA por serviço, e a medição de 2026-08-14 mostrou o tamanho do engano: a
     * certidão de inteiro teor alcança 3.347 municípios contra 3.090 da visualização — 257 a mais,
     * em 17 UFs (o Amapá vai de 1 para 15, Macapá inclusive). Com o serviço fixo em visualização,
     * o autocomplete escondia esses 257 e `RegistradoresCertidaoFonte::motivoIndisponivel()`
     * respondia "não existe no cadastro de cartórios do ONR" para município que emite certidão.
     * O serviço entra na CHAVE do cache: uma entrada por serviço, nunca uma servindo a outra.
     *
     * @return list<string>
     */
    public function municipios(string $uf, string $servico = self::SERVICO_VISUALIZACAO): array
    {
        $chave = self::chaveCacheMunicipios($uf, $servico);
        $ttl = (int) config('consultas.registradores.cotacao_cache_horas', 168);

        $cacheada = Cache::get($chave);
        if (is_array($cacheada)) {
            return $cacheada;
        }

        try {
            $lista = $this->buscarMunicipios($uf, $servico);
        } catch (\Throwable $e) {
            Log::warning('CotacaoRiDigital: falha ao listar municípios', [
                'uf' => $uf, 'servico' => $servico, 'erro' => $e->getMessage(),
            ]);

            $lista = [];
        }

        // Lista vazia não vira cache de uma semana: portal fora do ar por minutos não pode deixar
        // o autocomplete morto até a semana que vem.
        //
        // 🔴 O TTL curto é gravado UMA vez, no miss. Com `Cache::remember` + `Cache::put` depois, o
        // `put` rodava também nos HITS (o remember devolve o `[]` guardado sem executar o closure) e
        // empurrava a expiração a cada chamada: com o autocomplete disparando a cada tecla, a
        // entrada vazia se renovava para sempre e o portal nunca era reconsultado.
        Cache::put($chave, $lista, $lista === [] ? now()->addMinutes(15) : now()->addHours($ttl));

        return $lista;
    }

    /**
     * O município está na lista, ignorando acento e caixa? Mesma normalização que a cascata usa
     * para casar o `<option>` — se divergirem, o curto-circuito recusaria município válido.
     *
     * @param  list<string>  $conhecidos
     */
    private function reconhece(array $conhecidos, string $municipio): bool
    {
        $alvo = $this->normalizar($municipio);

        foreach ($conhecidos as $nome) {
            if ($this->normalizar($nome) === $alvo) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function buscarMunicipios(string $uf, string $servico = self::SERVICO_VISUALIZACAO): array
    {
        $html = $this->postback($this->get(), 'ddlServicos', ['ddlServicos' => $servico]);

        $estado = $this->opcaoPorTexto($html, 'ddlEstado', $this->nomeDoEstado($uf));
        if ($estado === null) {
            return [];
        }

        $html = $this->postback($html, 'ddlEstado', [
            'ddlServicos' => $servico,
            'ddlEstado' => $estado,
        ]);

        $nomes = [];
        foreach ($this->opcoes($html, 'ddlCidade') as $texto) {
            $nomes[] = trim((string) preg_replace('/\s*-\s*CAPITAL$/i', '', $texto));
        }

        return array_values(array_unique(array_filter($nomes)));
    }

    /**
     * Rol de CARTÓRIOS por município de uma UF, no serviço pedido — a lista nominal que a página só
     * revela no 4º passo da cascata.
     *
     * 🔴 A economia que torna isto viável: a cascata é escolhida UMA vez por UF (serviço → estado) e
     * daí em diante cada município é UM postback, reaproveitando o `__VIEWSTATE` da resposta
     * anterior — que é exatamente o que o navegador faz. Medir ingenuamente (voltar ao início a
     * cada município) custaria 4 requisições por município: ~13 mil contra ~3,4 mil.
     *
     * Não é cotação: nenhum `btnConsultar`, nenhum preço, nenhum custo. É leitura de dropdown.
     *
     * @param  callable(string, list<string>): void|null  $aoAndar  chamado a cada município medido
     * @return array<string, list<string>> município => cartórios, na ordem da página
     */
    public function cartoriosPorUf(
        string $uf,
        string $servico = self::SERVICO_CERTIDAO,
        int $pausaMicros = 0,
        ?callable $aoAndar = null,
    ): array {
        $html = $this->postback($this->get(), 'ddlServicos', ['ddlServicos' => $servico]);

        $estado = $this->opcaoPorTexto($html, 'ddlEstado', $this->nomeDoEstado($uf));
        if ($estado === null) {
            return [];
        }

        $base = ['ddlServicos' => $servico, 'ddlEstado' => $estado];
        $html = $this->postback($html, 'ddlEstado', $base);

        $saida = [];

        foreach ($this->opcoes($html, 'ddlCidade') as $valor => $texto) {
            $nome = trim((string) preg_replace('/\s*-\s*CAPITAL$/i', '', $texto));
            if ($nome === '') {
                continue;
            }

            try {
                $htmlCidade = $this->postback($html, 'ddlCidade', $base + ['ddlCidade' => $valor]);
            } catch (\Throwable $e) {
                Log::warning('CotacaoRiDigital: falha ao listar cartórios', [
                    'uf' => $uf, 'municipio' => $nome, 'servico' => $servico, 'erro' => $e->getMessage(),
                ]);

                continue;
            }

            $cartorios = array_values($this->opcoes($htmlCidade, 'ddlCartorio'));

            // Município sem cartório no dropdown NÃO entra: linha vazia na tela é pior que ausência,
            // porque parece cobertura medida e sem serventia.
            if ($cartorios !== []) {
                $saida[$nome] = $cartorios;
            }

            if ($aoAndar !== null) {
                $aoAndar($nome, $cartorios);
            }

            // A resposta mais nova carrega o viewstate válido para o próximo município.
            $html = $htmlCidade;

            if ($pausaMicros > 0) {
                usleep($pausaMicros);
            }
        }

        return $saida;
    }

    /**
     * Município mais parecido com o que foi digitado, ou null quando nada chega perto.
     *
     * O corte é proporcional ao tamanho (1 erro a cada 4 letras): "Taquatiringa" acha
     * "Taquaritinga" (12 letras, 2 de distância) mas "Santos" não vira "Salto" (6 letras, 2 de
     * distância). Sugestão errada custa mais que sugestão nenhuma — o usuário aceita e compra o
     * documento do cartório errado, que é emolumento gasto sem estorno possível.
     */
    public function municipioParecido(string $uf, string $digitado, string $servico = self::SERVICO_VISUALIZACAO): ?string
    {
        $alvo = $this->normalizar($digitado);
        if ($alvo === '') {
            return null;
        }

        $limite = max(1, (int) floor(mb_strlen($alvo) / 4));
        $melhor = null;
        $menorDistancia = PHP_INT_MAX;

        // A sugestão sai da lista DO SERVIÇO pedido: sugerir cidade que só faz visualização a quem
        // pede certidão troca um erro por outro, e o emolumento não volta.
        foreach ($this->municipios($uf, $servico) as $nome) {
            $distancia = levenshtein($alvo, $this->normalizar($nome));

            if ($distancia > 0 && $distancia <= $limite && $distancia < $menorDistancia) {
                $menorDistancia = $distancia;
                $melhor = $nome;
            }
        }

        return $melhor;
    }

    /**
     * Executa a cascata inteira. Devolve null quando qualquer passo não reconhece o alvo.
     *
     * @return array{valor: float, prazo: ?string}|null
     */
    private function cotar(string $uf, string $municipio, int $cartorio, string $servico, ?string $tipo = null): ?array
    {
        $html = $this->get();

        // Passo 1: escolher o serviço revela o dropdown de estados.
        $html = $this->postback($html, 'ddlServicos', ['ddlServicos' => $servico]);

        $estado = $this->opcaoPorTexto($html, 'ddlEstado', $this->nomeDoEstado($uf));
        if ($estado === null) {
            return null;
        }

        $base = ['ddlServicos' => $servico, 'ddlEstado' => $estado];
        $html = $this->postback($html, 'ddlEstado', $base);

        $cidade = $this->opcaoPorTexto($html, 'ddlCidade', $municipio);
        if ($cidade === null) {
            return null;
        }

        $base['ddlCidade'] = $cidade;
        $html = $this->postback($html, 'ddlCidade', $base);

        // O texto do cartório vem como "01º RI - TAQUARITINGA - SP": casa pelo ordinal no começo,
        // porque é o mesmo inteiro que o `matric/pedido` recebe em `cartorio`.
        $serventia = $this->opcaoCartorio($html, $cartorio);
        if ($serventia === null) {
            return null;
        }

        $base['ddlCartorio'] = $serventia;
        $html = $this->postback($html, 'ddlCartorio', $base);

        // Passo final: o botão. Sem ele a página volta sem nenhum valor.
        $html = $this->postback($html, '', $base + ['btnConsultar' => 'Consultar']);

        if ($tipo !== null) {
            return $this->linhaDoTipo($html, $tipo);
        }

        // A visualização não tem tabela: um valor só e nenhum prazo publicado nesta página.
        $valor = $this->valorDe($html);

        return $valor === null ? null : ['valor' => $valor, 'prazo' => null];
    }

    /**
     * Emolumento **e prazo publicado** de UM tipo de certidão dentro da tabela do cartório.
     *
     * A página do serviço CERTIDÃO não devolve um número: devolve uma tabela
     * `Tipo de Certidão × Pedido Por × Prazo de Resposta × Valor`, com ~49 linhas (medido em
     * Taquaritinga 1º RI, 2026-08-12). O `valorDe()` só serve para a visualização, que traz um
     * valor só.
     *
     * 🔴 Casar a LINHA, não o primeiro `R$` da página. Em Taquaritinga todos os tipos com preço
     * custam o mesmo (R$ 76,98), então pegar o primeiro daria certo por acaso — mas o cartório
     * pode ter preços diferentes por tipo, e pior: pode marcar justamente o inteiro teor como
     * **`INATIVO P/ ESSE CARTÓRIO`** enquanto outros tipos têm preço. Aí cotar o primeiro valor
     * venderia um documento que aquele cartório não emite, e a recusa vem FATURADA.
     *
     * Devolve `null` também para **`CÁLCULO CARTÓRIO`** (Vintenária, Cadeia Dominial, Agronegócio):
     * sem preço antecipado não há venda a preço fechado.
     *
     * Prefere a linha cuja chave de busca é a matrícula, que é a única que a API consegue pedir —
     * e, no inteiro teor, também a de 4 h úteis em vez de 5 dias.
     *
     * O prazo sai da MESMA linha, achado pelo conteúdo da célula e não pelo índice: medido em
     * 2026-08-13, há linhas SEM a célula de prazo (`Convenção de Condomínio` por Nº do Registro do
     * Livro 3, `Ações Reipersecutórias`, `Ônus Reais`) — e a 3ª coluna delas é o valor.
     *
     * @return array{valor: float, prazo: ?string}|null
     */
    private function linhaDoTipo(string $html, string $tipo): ?array
    {
        $alvo = $this->normalizar($tipo);
        $porMatricula = null;

        foreach ($this->linhasDaTabela($html) as $celulas) {
            if (count($celulas) < 3 || $this->normalizar($celulas[0]) !== $alvo) {
                continue;
            }

            $valor = $this->reais(end($celulas));

            if ($valor === null) {
                continue;   // INATIVO P/ ESSE CARTÓRIO, ou CÁLCULO CARTÓRIO
            }

            // 🔴 SÓ a linha cuja chave de busca é a matrícula. Não existe fallback para "qualquer
            // linha deste tipo": o `certid/pedido` só sabe mandar `matricula`, então uma linha de
            // Endereço ou Nome tem preço que NÃO conseguimos comprar. O caso concreto é o cartório
            // que marca a linha de matrícula como `INATIVO P/ ESSE CARTÓRIO` e mantém preço na de
            // endereço: com fallback, a venda fecharia e o pedido voltaria recusado e FATURADO.
            // Sem preço para a via da matrícula, a fonte fica indisponível — que é o desfecho certo.
            if (preg_match('/matr[íi]cula|cnm/iu', $celulas[1]) === 1) {
                $porMatricula ??= ['valor' => $valor, 'prazo' => $this->prazoDaLinha($celulas)];
            }
        }

        if ($porMatricula === null) {
            Log::warning('CotacaoRiDigital: tipo sem preço PARA A VIA DA MATRÍCULA neste cartório', [
                'tipo' => $tipo,
            ]);
        }

        return $porMatricula;
    }

    /**
     * A célula de prazo da linha, ou null quando a linha não publica prazo. Procurada entre as
     * células do MEIO — a primeira é o tipo, a segunda a via de busca e a última o valor.
     *
     * @param  list<string>  $celulas
     */
    private function prazoDaLinha(array $celulas): ?string
    {
        foreach (array_slice($celulas, 2, -1) as $celula) {
            if (PrazoTabelaRiDigital::ehPrazo($celula)) {
                return $celula;
            }
        }

        return null;
    }

    /**
     * Linhas da tabela de resultado, já sem marcação. Sem dependência de parser de HTML: a página é
     * WebForms e a tabela é `<tr>`/`<td>` simples.
     *
     * @return list<list<string>>
     */
    private function linhasDaTabela(string $html): array
    {
        preg_match_all('~<tr[^>]*>(.*?)</tr>~is', $html, $linhas);

        $saida = [];

        foreach ($linhas[1] ?? [] as $linha) {
            preg_match_all('~<t[dh][^>]*>(.*?)</t[dh]>~is', $linha, $celulas);

            $limpas = array_values(array_filter(array_map(
                fn ($c) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($c), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''),
                $celulas[1] ?? [],
            ), fn ($c) => $c !== ''));

            if ($limpas !== []) {
                $saida[] = $limpas;
            }
        }

        return $saida;
    }

    /** Valor monetário de uma célula, ou `null` se ela não for um preço (INATIVO / CÁLCULO CARTÓRIO). */
    private function reais(string $celula): ?float
    {
        return preg_match('/\b(\d{1,3}(?:\.\d{3})*,\d{2})\b/', $celula, $m) === 1
            ? (float) str_replace(',', '.', str_replace('.', '', $m[1]))
            : null;
    }

    private function get(): string
    {
        return Http::timeout(20)->get(self::URL)->body();
    }

    private function postback(string $html, string $target, array $campos): string
    {
        $payload = $this->estadoDe($html) + [
            '__EVENTTARGET' => $target,
            '__EVENTARGUMENT' => '',
        ] + $campos;

        return Http::timeout(20)->asForm()->post(self::URL, $payload)->body();
    }

    /** @return array<string,string> */
    private function estadoDe(string $html): array
    {
        $estado = [];

        foreach (self::CAMPOS_ESTADO as $campo) {
            if (preg_match('/id="'.$campo.'" value="([^"]*)"/', $html, $m) === 1) {
                $estado[$campo] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $estado;
    }

    /**
     * Valor do `<option>` cujo texto casa com o alvo, ignorando acento e caixa.
     *
     * 🔴 As CAPITAIS levam sufixo na página: "SÃO PAULO - CAPITAL", "RIO DE JANEIRO - CAPITAL"
     * (verificado em SP e RJ em 2026-08-11). Casar só por igualdade exata deixava justamente as
     * capitais de fora — os municípios de maior volume do produto. Por isso a segunda passada
     * compara sem o sufixo, em vez de afrouxar para `str_contains`, que casaria "SÃO PAULO" com
     * "SÃO PAULO DO POTENGI".
     */
    private function opcaoPorTexto(string $html, string $select, string $alvo): ?string
    {
        $alvoNormalizado = $this->normalizar($alvo);
        $opcoes = $this->opcoes($html, $select);

        foreach ($opcoes as $valor => $texto) {
            if ($this->normalizar($texto) === $alvoNormalizado) {
                return (string) $valor;
            }
        }

        foreach ($opcoes as $valor => $texto) {
            $semSufixo = preg_replace('/\s*-\s*capital$/', '', $this->normalizar($texto));

            if ($semSufixo === $alvoNormalizado) {
                return (string) $valor;
            }
        }

        return null;
    }

    private function opcaoCartorio(string $html, int $cartorio): ?string
    {
        foreach ($this->opcoes($html, 'ddlCartorio') as $valor => $texto) {
            // "01º RI - ..." → 1. `ltrim` do zero porque a página zera à esquerda e o contrato não.
            if (preg_match('/^\s*0*(\d+)\s*º/u', $texto, $m) === 1 && (int) $m[1] === $cartorio) {
                return (string) $valor;
            }
        }

        return null;
    }

    /** @return array<string,string> valor => texto */
    private function opcoes(string $html, string $select): array
    {
        if (preg_match('/id="'.$select.'".*?<\/select>/s', $html, $bloco) !== 1) {
            return [];
        }

        preg_match_all('/<option value="([^"]*)"[^>]*>([^<]*)<\/option>/', $bloco[0], $m, PREG_SET_ORDER);

        $opcoes = [];
        foreach ($m as $opcao) {
            $texto = trim(html_entity_decode($opcao[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($opcao[1] !== '' && $opcao[1] !== '0') {
                $opcoes[$opcao[1]] = $texto;
            }
        }

        return $opcoes;
    }

    /**
     * O valor na página de resultado.
     *
     * 🔴 Exige que a página traga UM único valor monetário. Se vierem vários, não dá para saber qual
     * é o emolumento do serviço pedido — e adivinhar aqui significa cobrar errado ou pagar do nosso
     * bolso. Nesse caso devolve null e a fonte fica indisponível.
     */
    private function valorDe(string $html): ?float
    {
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        preg_match_all('/\b(\d{1,3}(?:\.\d{3})*,\d{2})\b/', $texto, $m);
        $valores = array_values(array_unique($m[1] ?? []));

        if (count($valores) !== 1) {
            Log::warning('CotacaoRiDigital: resultado sem valor único', ['valores' => $valores]);

            return null;
        }

        return (float) str_replace(',', '.', str_replace('.', '', $valores[0]));
    }

    private function normalizar(string $texto): string
    {
        $semAcento = strtr(mb_strtolower(trim($texto)), [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'ê' => 'e', 'è' => 'e',
            'í' => 'i', 'î' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);

        return preg_replace('/\s+/', ' ', $semAcento) ?? $semAcento;
    }

    /**
     * A página lista o estado por extenso; o resto do motor fala UF.
     *
     * O mapa mora em `App\Support\Uf` — a mesma tabela alimenta o painel de cobertura da Busca de
     * Bens, e duas cópias divergem no dia em que uma delas for corrigida.
     */
    private function nomeDoEstado(string $uf): string
    {
        return Uf::nome($uf);
    }
}
