<?php

namespace App\Services\Publico;

use App\Services\Consultas\Fontes\CadastroFonte;
use App\Services\Consultas\Providers\MinhaReceitaProvider;
use App\Support\Cnpj;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Consulta cadastral PÚBLICA de CNPJ — sem login, sem saldo, sem cobrança.
 *
 * É a mesma origem da fonte `cadastro` do app (minhareceita.org, que serve o dado aberto da RFB) e
 * a MESMA normalização (`CadastroFonte::normalizar`). Fonte única de propósito: se o mapeamento de
 * campo mudar lá, muda aqui — página pública e consulta paga não podem divergir sobre o que a
 * Receita diz do mesmo CNPJ.
 *
 * O que esta classe acrescenta ao normalizado é só o que a página pública precisa e o app não usa:
 * cache compartilhado por CNPJ, derivados de apresentação (idade, matriz/filial legível) e o corte
 * de dado pessoal para visitante anônimo.
 */
final class ConsultaCnpjPublicaService
{
    /**
     * O dado aberto da RFB é republicado uma vez por mês. 12h de cache é folgado para o dado e
     * ainda assim curto o bastante para uma correção de situação cadastral aparecer no mesmo dia.
     */
    public const CACHE_HORAS = 12;

    /** Mude quando o shape normalizado ganhar campo que caches antigos não possuem. */
    private const CACHE_VERSAO = 2;

    public function __construct(
        private readonly MinhaReceitaProvider $provider,
        private readonly CadastroFonte $fonte,
        private readonly RemocaoSocioPublico $remocoes,
    ) {}

    /**
     * @return array{status:string, cnpj:string, dados:array, consultado_em:?string, do_cache:bool}
     *
     * `status`: `sucesso` | `nao_encontrado` | `indisponivel`. A separação importa — "a Receita não
     * tem esse CNPJ" e "a origem não respondeu" viram telas diferentes, e tratar as duas como
     * "nada consta" é o defeito que a busca de bens já pagou uma vez para aprender.
     */
    public function consultar(string $cnpjBruto): array
    {
        $cnpj = Cnpj::digitos($cnpjBruto);

        if (! Cnpj::valido($cnpj)) {
            return $this->vazio($cnpj, 'nao_encontrado');
        }

        $chave = $this->chaveCache($cnpj);
        $doCache = Cache::has($chave);

        $payload = Cache::remember($chave, now()->addHours(self::CACHE_HORAS), function () use ($cnpj) {
            try {
                // Sem a reserva CNPJ.ws: este é o caminho do tráfego de robô de busca, que
                // esgotaria a cota de 3/min que o lote do cliente precisa (ver CnpjWsCadastro).
                $resposta = $this->provider->consultar('', ['cnpj' => $cnpj, 'reserva' => false]);
            } catch (\Throwable) {
                // `Http::get()` LANÇA em DNS, conexão recusada e timeout — só devolve
                // `RespostaProvider` quando alguma resposta HTTP chegou. Sem este catch, a forma
                // MAIS COMUM de "a minhareceita caiu" pulava o ramo `indisponivel` inteiro e virava
                // 500, deixando a tela de 503 inalcançável justamente no caso para o qual ela foi
                // escrita. O caminho pago escapa porque roda dentro de `ProcessarConsultaJob`, com
                // retry de fila; esta chamada é síncrona e não tem essa rede.
                return null;
            }

            // Falha de origem NÃO entra no cache com validade cheia: seria transformar uma queda de
            // 30 segundos da minhareceita em 12 horas de "indisponível" para todo mundo.
            if ($resposta->status !== 'sucesso' && $resposta->status !== 'nao_encontrado') {
                return null;
            }

            return [
                'status' => $resposta->status,
                'dados' => $resposta->status === 'sucesso'
                    ? $this->fonte->normalizar($resposta->raw, 'sucesso')
                    : [],
                'consultado_em' => now()->toIso8601String(),
            ];
        });

        if ($payload === null) {
            Cache::forget($chave);

            return $this->vazio($cnpj, 'indisponivel');
        }

        return $this->doPayload($cnpj, $payload, $doCache);
    }

    /**
     * As mesmas fichas de `consultar()`, para uma LISTA — cache lido de uma vez e as faltantes
     * buscadas em paralelo.
     *
     * Motivo: o canvas de investigação completa até `rfb.enriquecimento_max` empresas por
     * montagem, e o caminho de uma ficha só custava ali duas coisas caras. A rede era serial
     * (8 idas de ~600 ms empilhadas viravam ~5 s de tela vazia), e o cache é `database` — cada
     * `Cache::has` seguido de `Cache::get` é uma linha lida por CNPJ, o que sozinho respondia por
     * um terço das queries de abrir um quadro grande.
     *
     * O contrato por item é IDÊNTICO ao de `consultar()`: mesmo shape, mesmo cache, mesma
     * classificação de status. Só a ordem das idas muda.
     *
     * @param  list<string>  $cnpjsBrutos
     * @param  int  $limiteNovas  teto de chamadas NOVAS à origem, DECREMENTADO pelo que foi gasto.
     *                            Sai por referência porque o orçamento é do chamador e atravessa
     *                            vários lotes (o grafo chama um por nível da caminhada); contar
     *                            fora exigiria um `emCache` por CNPJ, que no cache `database` é
     *                            exatamente a query que este método existe para eliminar.
     * @return array<string, array{status:string, cnpj:string, dados:array, consultado_em:?string, do_cache:bool}>
     */
    public function consultarMuitas(array $cnpjsBrutos, int &$limiteNovas): array
    {
        $cnpjs = array_values(array_unique(array_filter(
            array_map(static fn ($c) => Cnpj::digitos((string) $c), $cnpjsBrutos),
            static fn (string $cnpj) => Cnpj::valido($cnpj),
        )));

        if ($cnpjs === []) {
            return [];
        }

        $chaves = [];
        foreach ($cnpjs as $cnpj) {
            $chaves[$cnpj] = $this->chaveCache($cnpj);
        }

        // UMA leitura para todos. `Cache::many` devolve `null` para o que não existe, então a
        // ausência continua distinguível sem um `has` extra por chave.
        $cacheados = Cache::many(array_values($chaves));

        $saida = [];
        $faltando = [];

        foreach ($cnpjs as $cnpj) {
            $payload = $cacheados[$chaves[$cnpj]] ?? null;

            if (is_array($payload)) {
                $saida[$cnpj] = $this->doPayload($cnpj, $payload, doCache: true);

                continue;
            }

            $faltando[] = $cnpj;
        }

        $buscar = array_slice($faltando, 0, max(0, $limiteNovas));
        $limiteNovas -= count($buscar);

        if ($buscar === []) {
            return $saida;
        }

        try {
            $respostas = $this->provider->consultarMuitos($buscar);
        } catch (\Throwable) {
            // Mesma rede de segurança do caminho de uma ficha só: DNS morto e conexão recusada
            // LANÇAM, e sem isto a forma mais comum de "a minhareceita caiu" viraria 500 na
            // abertura do quadro em vez de um card explicitamente magro.
            return $saida;
        }

        foreach ($buscar as $cnpj) {
            $resposta = $respostas[$cnpj] ?? null;

            if ($resposta === null
                || ($resposta->status !== 'sucesso' && $resposta->status !== 'nao_encontrado')) {
                // Falha de origem NÃO entra no cache: seria transformar uma queda de 30 segundos
                // em 12 horas de "indisponível" para todo mundo.
                $saida[$cnpj] = $this->vazio($cnpj, 'indisponivel');

                continue;
            }

            $payload = [
                'status' => $resposta->status,
                'dados' => $resposta->status === 'sucesso'
                    ? $this->fonte->normalizar($resposta->raw, 'sucesso')
                    : [],
                'consultado_em' => now()->toIso8601String(),
            ];

            Cache::put($chaves[$cnpj], $payload, now()->addHours(self::CACHE_HORAS));

            $saida[$cnpj] = $this->doPayload($cnpj, $payload, doCache: false);
        }

        return $saida;
    }

    /** Payload cacheado → resposta pública. Fonte única do shape entre `consultar()` e o lote. */
    private function doPayload(string $cnpj, array $payload, bool $doCache): array
    {
        if (($payload['status'] ?? null) !== 'sucesso') {
            return $this->vazio($cnpj, 'nao_encontrado', $payload['consultado_em'] ?? null);
        }

        return [
            'status' => 'sucesso',
            'cnpj' => $cnpj,
            'dados' => $this->derivar($cnpj, (array) ($payload['dados'] ?? [])),
            'consultado_em' => $payload['consultado_em'] ?? null,
            'do_cache' => $doCache,
        ];
    }

    /**
     * A mesma ficha de `consultar()`, SÓ se já estiver no cache — nunca chama a origem.
     *
     * Para caminho síncrono que não pode esperar a minhareceita (timeout de 20s), como o POST do
     * /cadastro: a tela já consultou ao sair do campo CNPJ, então o cache está quente no fluxo
     * normal, e sem ele o chamador segue com o próprio fallback.
     *
     * @return array{status:string, cnpj:string, dados:array, consultado_em:?string, do_cache:bool}|null
     */
    public function doCache(string $cnpjBruto): ?array
    {
        $cnpj = Cnpj::digitos($cnpjBruto);

        if (! Cnpj::valido($cnpj)) {
            return null;
        }

        $payload = Cache::get($this->chaveCache($cnpj));

        return is_array($payload) ? $this->doPayload($cnpj, $payload, doCache: true) : null;
    }

    /** A ficha já pode ser lida sem rede e, portanto, não deve consumir o teto do lote síncrono. */
    public function emCache(string $cnpjBruto): bool
    {
        $cnpj = Cnpj::digitos($cnpjBruto);

        return Cnpj::valido($cnpj) && Cache::has($this->chaveCache($cnpj));
    }

    /**
     * Corta o que não deve sair sem login. O CPF de sócio que a RFB publica já vem mascarado
     * (`***112108**`, 6 dígitos do meio) — republicar isso numa página aberta e indexável entrega
     * de graça o material de correlação em massa que o mascaramento existe para dificultar.
     * Nome e qualificação do sócio ficam: são o que a consulta pública da própria Receita mostra.
     *
     * Ligável por config para quando a página tiver sessão autenticada por trás.
     */
    public function paraVisitante(array $dados): array
    {
        // A mesma resposta normalizada alimenta áreas autenticadas (ficha e investigação). O corte
        // pertence a esta fronteira anônima, não a `derivar()`: removê-lo antes fazia o e-mail
        // desaparecer também do canvas privado, embora nunca saísse pela rota pública.
        unset($dados['email']);
        // Corte LGPD ANTES do early-return do CPF: o sócio que pediu para sair some em qualquer
        // configuração, inclusive na que um dia voltar a exibir o documento.
        $dados = $this->remocoes->aplicar($dados);

        if (config('consultas.publico.exibir_cpf_socio', false)) {
            return $dados;
        }

        $dados['qsa'] = array_map(static function (array $socio) {
            $socio['cpf_cnpj'] = null;

            return $socio;
        }, $dados['qsa'] ?? []);

        return $dados;
    }

    /**
     * Derivados de apresentação. Nenhum deles inventa dado: todos saem do que já veio da RFB.
     */
    private function derivar(string $cnpj, array $dados): array
    {
        $inicio = $dados['data_inicio_atividade'] ?? null;
        $anos = null;

        if (is_string($inicio) && $inicio !== '') {
            try {
                // `diffInYears` devolve float no Carbon 3 — sem o corte, a tela mostrava
                // "12.869492738014 ano(s)".
                $anos = (int) floor(Carbon::parse($inicio)->diffInYears(now()));
            } catch (\Throwable) {
                $anos = null;
            }
        }

        $dados['cnpj'] = $cnpj;
        $dados['cnpj_formatado'] = Cnpj::formatar($cnpj);
        $dados['cnpj_raiz'] = substr($cnpj, 0, 8);
        $dados['matriz_cnpj'] = Cnpj::matriz($cnpj);
        $dados['eh_filial'] = Cnpj::ehFilial($cnpj);
        $dados['idade_anos'] = $anos;
        $dados['ativa'] = ($dados['situacao_cadastral_codigo'] ?? null) == 2;

        return $dados;
    }

    private function vazio(string $cnpj, string $status, ?string $consultadoEm = null): array
    {
        return [
            'status' => $status,
            'cnpj' => $cnpj,
            'dados' => [],
            'consultado_em' => $consultadoEm,
            'do_cache' => false,
        ];
    }

    private function chaveCache(string $cnpj): string
    {
        return 'consulta_cnpj_publica:v'.self::CACHE_VERSAO.":{$cnpj}";
    }

    /**
     * Linhas do export tabular (CSV/XLSX). Uma linha por atributo — formato que abre no Excel sem
     * tratamento e sobrevive a campo novo aparecendo na RFB.
     *
     * @return array<int, array{0:string, 1:string, 2:string}>
     */
    public function linhasExport(array $dados): array
    {
        $texto = static fn ($v) => $v === null || $v === '' ? '' : (string) $v;
        $simNao = static fn ($v) => $v ? 'Sim' : 'Não';
        $endereco = $dados['endereco'] ?? [];

        $linhas = [
            ['Identificação', 'CNPJ', $texto($dados['cnpj_formatado'] ?? null)],
            ['Identificação', 'Razão social', $texto($dados['razao_social'] ?? null)],
            ['Identificação', 'Nome fantasia', $texto($dados['nome_fantasia'] ?? null)],
            ['Identificação', 'Matriz ou filial', $texto($dados['matriz_filial'] ?? null)],
            ['Identificação', 'Natureza jurídica', $texto($dados['natureza_juridica'] ?? null)],
            ['Identificação', 'Porte', $texto($dados['porte'] ?? null)],
            ['Identificação', 'Capital social', $texto($dados['capital_social'] ?? null)],
            ['Identificação', 'Início da atividade', $texto($dados['data_inicio_atividade'] ?? null)],
            ['Situação', 'Situação cadastral', $texto($dados['situacao_cadastral'] ?? null)],
            ['Situação', 'Motivo da situação', $texto($dados['motivo_situacao_cadastral'] ?? null)],
            ['Tributação', 'Regime tributário', $texto($dados['regime_tributario'] ?? null)],
            ['Tributação', 'Optante pelo Simples', $simNao($dados['simples_nacional'] ?? false)],
            ['Tributação', 'Opção pelo Simples em', $texto($dados['data_opcao_simples'] ?? null)],
            ['Tributação', 'Exclusão do Simples em', $texto($dados['data_exclusao_simples'] ?? null)],
            ['Tributação', 'MEI', $simNao($dados['mei'] ?? false)],
            ['Endereço', 'Logradouro', trim($texto($endereco['tipo_logradouro'] ?? null).' '.$texto($endereco['logradouro'] ?? null))],
            ['Endereço', 'Número', $texto($endereco['numero'] ?? null)],
            ['Endereço', 'Complemento', $texto($endereco['complemento'] ?? null)],
            ['Endereço', 'Bairro', $texto($endereco['bairro'] ?? null)],
            ['Endereço', 'Município', $texto($endereco['municipio'] ?? null)],
            ['Endereço', 'UF', $texto($endereco['uf'] ?? null)],
            ['Endereço', 'CEP', $texto($endereco['cep'] ?? null)],
            ['Contato', 'Telefone 1', $texto($dados['telefone_1'] ?? null)],
            ['Contato', 'Telefone 2', $texto($dados['telefone_2'] ?? null)],
        ];

        foreach ($dados['cnaes'] ?? [] as $cnae) {
            $linhas[] = [
                ($cnae['principal'] ?? false) ? 'CNAE principal' : 'CNAE secundário',
                $texto($cnae['codigo'] ?? null),
                $texto($cnae['descricao'] ?? null),
            ];
        }

        foreach ($dados['regime_tributario_historico'] ?? [] as $ano) {
            $linhas[] = ['Forma de tributação', $texto($ano['ano'] ?? null), $texto($ano['forma'] ?? null)];
        }

        foreach ($dados['qsa'] ?? [] as $socio) {
            // Montado por partes, não por `trim` de sufixo: o 2º argumento de `trim` é uma LISTA DE
            // CARACTERES, então ` ·desde ` comia o `e` final de "Presidente" quando a data faltava
            // (medido: vira "President"). E `·` tem 2 bytes, que o `trim` byte a byte pode partir.
            $partes = array_filter([
                $texto($socio['qualificacao'] ?? null),
                $texto($socio['data_entrada'] ?? null) !== '' ? 'desde '.$texto($socio['data_entrada']) : '',
            ]);

            $linhas[] = [
                'Quadro societário',
                $texto($socio['nome'] ?? null),
                implode(' · ', $partes),
            ];
        }

        return $linhas;
    }
}
