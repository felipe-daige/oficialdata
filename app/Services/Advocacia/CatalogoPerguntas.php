<?php

namespace App\Services\Advocacia;

use App\Models\ConsultaPergunta;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\Pergunta;
use App\Support\FonteSensivel;
use App\Support\Planos\EscadaPlanos;

/**
 * Deriva as perguntas (fase 1: tribunais e integridade) do catálogo de fontes existente.
 *
 * Tribunal = prefixo da chave da fonte processual (`tjba_*`, `trf4_*`); o resto vem de
 * `advocacia.perguntas_compostas`. Pertencer à cota mensal é decisão única de
 * `EscadaPlanos::ordinaria()` — aqui só se consulta.
 */
class CatalogoPerguntas
{
    /** Último recurso: só sobra quando a fonte não entrega e o catálogo não publica motivo nenhum. */
    private const SEM_MOTIVO = 'No momento nenhuma das fontes desta pergunta está disponível.';

    /**
     * Memória POR INSTÂNCIA (a classe não tem binding no container, então cada `app()` devolve
     * instância nova e nada atravessa requisição): `CatalogoPautas::resolver()` reconstruía
     * `universo()` três vezes e `grupos()` duas, e o turno do assistente pagava ~1 s por isso.
     *
     * @var list<Pergunta>|null
     */
    private ?array $universoMemo = null;

    /** @var array<string, array<string, array{estado: string, entrega: bool, motivo: ?string}>> */
    private array $estadosMemo = [];

    public function __construct(private readonly CatalogoFontesAvulsas $catalogo) {}

    /**
     * Decide QUAIS PERGUNTAS EXISTEM para este usuário: card sem nenhuma fonte visível não é listado.
     * Quais FONTES rodam para um alvo (tipo de pessoa, manutenção, requisitos) é decisão do
     * `ResumoPergunta`; `Pergunta->fontes` segue o conjunto canônico, sem filtro.
     *
     * @return list<Pergunta>
     */
    public function todas(?string $tipoPessoa = null, ?int $userId = null): array
    {
        $visiveis = $this->visiveis($tipoPessoa, $userId);

        return array_values(array_filter(
            $this->universo(),
            // 🔴 O filtro de TIPO vem ANTES do curto-circuito: pergunta marcada PF que declara não
            // entregar aparecia num alvo PJ, enquanto `semEntrega()` a filtrava — duas listas da
            // mesma camada discordando sobre o mesmo alvo.
            fn (Pergunta $p) => $this->doTipo($p, $tipoPessoa)
                && ($p->declaraNaoEntregar() || $this->aparece($p, $visiveis)),
        ));
    }

    /**
     * Responde "esta pergunta APARECE na tela?" (usado só por `todas()`): fonte presente no
     * catálogo, mesmo em manutenção, para a pergunta ser listada com a pendência nomeada.
     * null = sem contexto, tudo conta como visível.
     *
     * @return array<string, true>|null
     */
    private function visiveis(?string $tipoPessoa, ?int $userId): ?array
    {
        if ($tipoPessoa === null && $userId === null) {
            return null;
        }

        return array_fill_keys(array_keys($this->estados($tipoPessoa, $userId)), true);
    }

    /** @param array<string, true>|null $visiveis */
    private function aparece(Pergunta $p, ?array $visiveis): bool
    {
        return $visiveis === null || array_filter($p->fontes, fn (string $f) => isset($visiveis[$f])) !== [];
    }

    private function doTipo(Pergunta $p, ?string $tipoPessoa): bool
    {
        return $tipoPessoa === null || $p->tipoPessoa === null || $p->tipoPessoa === $tipoPessoa;
    }

    /**
     * Estado de cada fonte do catálogo neste contexto, montado UMA vez por (tipo de alvo, usuário).
     *
     * `entrega` = `estado = disponivel`, ou `orcamento` com `orcamento_disponivel` (orçamento
     * vende); manutenção, indisponível e em breve não entregam, mesmo visíveis na tela. `motivo` é
     * a frase que o PRÓPRIO card da fonte publica — é ela que `semEntrega()` devolve, verbatim.
     *
     * 🔴 Fonte que não aceita este tipo de alvo não aparece aqui: `grupos()` a descarta pelo tipo, e
     * "não existe para um CNPJ" é frase diferente de "não entrega agora" (ver `situacao()`).
     *
     * @return array<string, array{estado: string, entrega: bool, motivo: ?string}>
     */
    private function estados(?string $tipoPessoa, ?int $userId): array
    {
        $memo = ($tipoPessoa ?? '*').'|'.($userId ?? '*');
        if (isset($this->estadosMemo[$memo])) {
            return $this->estadosMemo[$memo];
        }

        $estados = [];
        foreach ($this->catalogo->grupos($tipoPessoa, $userId) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                $estado = (string) ($fonte['estado'] ?? '');
                $entrega = $estado === 'disponivel'
                    || ($estado === 'orcamento' && ! empty($fonte['orcamento_disponivel']));
                $estados[$fonte['chave']] = [
                    'estado' => $estado,
                    'entrega' => $entrega,
                    'motivo' => match (true) {
                        $entrega => null,
                        filled($fonte['motivo_manutencao'] ?? null) => (string) $fonte['motivo_manutencao'],
                        default => $this->motivoSemCard($fonte, $tipoPessoa),
                    },
                ];
            }
        }

        return $this->estadosMemo[$memo] = $estados;
    }

    /**
     * Os dois casos em que a fonte não entrega e o card NÃO publica frase: ela está pronta, não
     * está pausada e nem em manutenção — o que falta é um gate de ALVO ou de CONTA.
     * `CatalogoFontesAvulsas::motivoManutencao()` devolve null nos dois, e o card se contenta com o
     * selo de estado; a pergunta precisa da frase, e ela diz o que fazer, nunca ausência.
     *
     * @param  array<string, mixed>  $fonte
     */
    private function motivoSemCard(array $fonte, ?string $tipoPessoa): ?string
    {
        if ($tipoPessoa !== null && in_array($tipoPessoa, (array) ($fonte['tipos_pessoa_em_manutencao'] ?? []), true)) {
            return 'Esta fonte ainda não atende este tipo de alvo; estamos integrando.';
        }
        if (FonteSensivel::exigeLiberacao((string) $fonte['chave'])) {
            return 'Fonte de dado pessoal liberada conta por conta: peça a habilitação ao suporte.';
        }

        return null;
    }

    /**
     * Das `$chaves`, só as que ENTREGAM agora para este tipo de alvo, cada uma com o estado
     * (`disponivel` ou `orcamento`), na ordem em que vieram.
     *
     * É o filtro que o roteiro do assistente aplica antes de citar fonte de exemplo: mandar ao
     * modelo fonte que não roda no alvo foi o defeito do pedido real de 09/11/2026 (um CPF recebeu
     * `cadastro`, de CNPJ, e `certidao_tcu`, que não existe para PF).
     *
     * @param  list<string>  $chaves
     * @return array<string, string> chave => estado
     */
    public function estadoDasQueEntregam(array $chaves, ?string $tipoPessoa = null, ?int $userId = null): array
    {
        $estados = $this->estados($tipoPessoa, $userId);
        $saida = [];
        foreach ($chaves as $chave) {
            if (($estados[$chave]['entrega'] ?? false) === true) {
                $saida[$chave] = $estados[$chave]['estado'];
            }
        }

        return $saida;
    }

    /**
     * Por que esta pergunta não entrega, nas três verdades que não se confundem — a frase genérica
     * única era a maior mentira da camada (143 de 324 combinações de pauta × alvo × UF, 10/11/2026):
     *
     * - `entrega`: alguma fonte dela entrega agora;
     * - `nao_se_aplica`: NENHUMA fonte dela existe para este tipo de alvo (existe para o outro);
     * - `sem_entrega`: existe para este alvo e não entrega agora, com o `motivo` do catálogo.
     *
     * @return array{situacao: string, motivo: ?string}
     */
    private function situacao(Pergunta $p, ?string $tipoPessoa, ?int $userId): array
    {
        $estados = $this->estados($tipoPessoa, $userId);
        $motivos = [];
        $presentes = 0;
        foreach ($p->fontes as $f) {
            if (! isset($estados[$f])) {
                continue;
            }
            $presentes++;
            if ($estados[$f]['entrega']) {
                return ['situacao' => 'entrega', 'motivo' => null];
            }
            if ($estados[$f]['motivo'] !== null) {
                $motivos[] = $estados[$f]['motivo'];
            }
        }

        if ($presentes === 0) {
            // Nada da pergunta aparece para este alvo: se as fontes existem para o OUTRO tipo, a
            // frase é "não se aplica a este alvo"; se não existem para ninguém, saíram do catálogo.
            return $this->existemNoCatalogo($p->fontes, $userId)
                ? ['situacao' => 'nao_se_aplica', 'motivo' => null]
                : ['situacao' => 'sem_entrega', 'motivo' => 'Nenhuma fonte desta pergunta está no catálogo hoje.'];
        }

        return ['situacao' => 'sem_entrega', 'motivo' => $this->motivoDe($motivos)];
    }

    /** @param  list<string>  $fontes */
    private function existemNoCatalogo(array $fontes, ?int $userId): bool
    {
        $todas = $this->estados(null, $userId);
        foreach ($fontes as $f) {
            if (isset($todas[$f])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A frase é a do CATÁLOGO, verbatim — a mesma que o card da fonte publica. Nunca se inventa
     * texto novo quando a origem já tem um.
     *
     * 🔴 "Falta o primeiro depósito" vence os outros motivos: não é ausência de produto, é destrave
     * de conta, e é o único caso em que o cliente tem o que fazer. Dizer "não entregamos" ali é
     * perder a venda com a resposta certa na mão (medido no usuário 659, em `protestos` e
     * `como_paga`, 10/11/2026).
     *
     * @param  list<string>  $motivos
     */
    private function motivoDe(array $motivos): ?string
    {
        $distintos = array_values(array_unique($motivos));
        if (in_array(ExigeDeposito::MOTIVO, $distintos, true)) {
            return ExigeDeposito::MOTIVO;
        }

        return $distintos === [] ? null : implode(' ', $distintos);
    }

    /**
     * O que o sistema NÃO entrega PARA ESTE ALVO, com o motivo real: cobertura declarada
     * `sem_entrega`/`fora_do_catalogo`, ou pergunta que parou de entregar sozinha, sem ninguém
     * reescrever `cobertura`. Pode coincidir com `todas()`: existe, está na tela, não entrega agora.
     *
     * Fora daqui: pergunta cuja fonte nenhuma existe para este tipo de alvo (é de `naoSeAplica()`),
     * pergunta sem fonte que não declare cobertura, e pergunta que declara `sem_entrega` cuja fonte
     * VOLTOU a entregar — cobertura declarada se desfaz, senão `marcas` seguiria dizendo
     * "indisponível" com `inpi_marcas_titular` no ar. Quem acusa a linha a limpar é `pauta:drift`.
     *
     * @return list<Pergunta>
     */
    public function semEntrega(?string $tipoPessoa = null, ?int $userId = null): array
    {
        $sem = [];
        foreach ($this->universo() as $p) {
            if (! $this->doTipo($p, $tipoPessoa)) {
                continue;
            }
            $situacao = $p->fontes === []
                ? ['situacao' => 'sem_entrega', 'motivo' => null]
                : $this->situacao($p, $tipoPessoa, $userId);

            if ($p->declaraNaoEntregar()) {
                if ($situacao['situacao'] !== 'entrega') {
                    $sem[] = $p;
                }

                continue;
            }
            if ($p->fontes === [] || $situacao['situacao'] !== 'sem_entrega') {
                continue;
            }

            $sem[] = new Pergunta(
                chave: $p->chave, rotulo: $p->rotulo, texto: $p->texto, fontes: $p->fontes, padrao: [],
                uf: $p->uf, cobertura: 'sem_entrega',
                // O motivo vivo do catálogo vem primeiro; a `resposta` curada da tela é o reserva.
                resposta: $situacao['motivo'] ?? $p->resposta ?? self::SEM_MOTIVO,
                tipoPessoa: $p->tipoPessoa,
            );
        }

        return $sem;
    }

    /**
     * Pergunta cuja fonte NENHUMA existe para este tipo de alvo — "não se aplica a um CNPJ" é frase
     * diferente de "não entregamos", e trocar uma pela outra faz o assistente mentir com a verdade
     * na mão. Mutuamente exclusiva com `semEntrega()`: cada pergunta cai em exatamente uma.
     *
     * Sem tipo de alvo não existe a pergunta: devolve lista vazia.
     *
     * @return list<Pergunta>
     */
    public function naoSeAplica(?string $tipoPessoa = null, ?int $userId = null): array
    {
        if ($tipoPessoa === null) {
            return [];
        }

        $fora = [];
        foreach ($this->universo() as $p) {
            if ($p->fontes === [] || $p->declaraNaoEntregar() || ! $this->doTipo($p, $tipoPessoa)) {
                continue;
            }
            if ($this->situacao($p, $tipoPessoa, $userId)['situacao'] === 'nao_se_aplica') {
                $fora[] = $p;
            }
        }

        return $fora;
    }

    /**
     * Universo inteiro indexado por chave, montado UMA vez (config + banco): para quem resolve
     * muitas chaves de uma vez e não pode pagar `de()` por chave.
     *
     * @return array<string, Pergunta>
     */
    public function indexadas(): array
    {
        $porChave = [];
        foreach ($this->universo() as $p) {
            $porChave[$p->chave] = $p;
        }

        return $porChave;
    }

    public function de(string $chave): ?Pergunta
    {
        foreach ($this->universo() as $pergunta) {
            if ($pergunta->chave === $chave) {
                return $pergunta;
            }
        }

        return null;
    }

    /**
     * @deprecated uma fonte pode responder várias perguntas; usar `perguntasDaFonte()`.
     */
    public function daFonte(string $chaveFonte): ?string
    {
        return $this->perguntasDaFonte($chaveFonte)[0] ?? null;
    }

    /** @return list<string> chaves de todas as perguntas que contêm a fonte */
    public function perguntasDaFonte(string $chaveFonte): array
    {
        $chaves = [];
        foreach ($this->universo() as $pergunta) {
            if (in_array($chaveFonte, $pergunta->fontes, true)) {
                $chaves[] = $pergunta->chave;
            }
        }

        return $chaves;
    }

    /** @return list<Pergunta> */
    private function universo(): array
    {
        return $this->universoMemo ??= $this->montarUniverso();
    }

    /** @return list<Pergunta> */
    private function montarUniverso(): array
    {
        $compostas = (array) config('advocacia.perguntas_compostas', []);
        $deCompostas = [];
        foreach ($compostas as $def) {
            $deCompostas = array_merge($deCompostas, (array) ($def['fontes'] ?? []));
        }

        $porTribunal = [];
        foreach ((array) config('advocacia.grupos.processual.fontes', []) as $fonte) {
            if (in_array($fonte, $deCompostas, true)) {
                continue;
            }
            $porTribunal[$this->prefixo($fonte)][] = $fonte;
        }

        $perguntas = [];
        foreach ($porTribunal as $prefixo => $fontes) {
            $marca = $this->catalogo->marcaOrgao($fontes[0])['nome'] ?? null;
            $rotulo = is_string($marca) && $marca !== '' ? $marca : strtoupper($prefixo);
            $perguntas[] = new Pergunta(
                chave: "processos_{$prefixo}",
                rotulo: $rotulo,
                texto: "Há processos contra este alvo no {$rotulo}?",
                fontes: $fontes,
                padrao: $this->padrao($fontes),
                uf: $this->ufDoTribunal($prefixo),
            );
        }

        $disponiveis = array_flip($this->catalogo->chavesDisponiveis());
        $porCertidao = [];
        foreach ((array) config('advocacia.grupos.judicial.fontes', []) as $fonte) {
            $porCertidao[$this->tribunalDaCertidao($fonte)][$this->materiaDaCertidao($fonte)][] = $fonte;
        }
        foreach ($porCertidao as $tribunal => $materias) {
            foreach ($materias as $materia => $fontes) {
                $marca = $this->catalogo->marcaOrgao($fontes[0])['nome'] ?? null;
                $orgao = is_string($marca) && $marca !== '' ? $marca : strtoupper($tribunal);
                $nome = self::MATERIAS[$materia];
                $perguntas[] = new Pergunta(
                    chave: "certidoes_{$tribunal}_{$materia}",
                    rotulo: $materia === 'geral' ? "{$orgao} · certidão" : "{$orgao} · certidão {$nome}",
                    texto: match ($materia) {
                        'geral' => "Há certidão do {$orgao} contra este alvo?",
                        'outras' => "Há outras certidões do {$orgao} para este alvo?",
                        default => "Há certidão {$nome} do {$orgao} para este alvo?",
                    },
                    fontes: $fontes,
                    padrao: array_values(array_filter($this->padrao($fontes), fn (string $f) => isset($disponiveis[$f]))),
                    uf: $this->ufDoTribunal($tribunal),
                );
            }
        }

        foreach ($compostas as $chave => $def) {
            $fontes = array_values((array) ($def['fontes'] ?? []));
            $perguntas[] = new Pergunta(
                chave: (string) $chave,
                rotulo: (string) ($def['rotulo'] ?? $chave),
                texto: (string) ($def['texto'] ?? ''),
                fontes: $fontes,
                padrao: $this->padrao($fontes),
                uf: $def['uf'] ?? null,
            );
        }

        // O banco vence a derivada em colisão de chave: corrige pergunta de tribunal sem deploy.
        $porChave = [];
        foreach ($perguntas as $pergunta) {
            $porChave[$pergunta->chave] = $pergunta;
        }
        foreach (ConsultaPergunta::ativas()->get() as $m) {
            $porChave[$m->chave] = new Pergunta(
                chave: $m->chave,
                rotulo: $m->rotulo,
                texto: $m->texto,
                fontes: array_values((array) $m->fontes),
                padrao: array_values((array) $m->padrao),
                uf: $m->uf,
                cobertura: $m->cobertura,
                resposta: $m->resposta,
                tipoPessoa: $m->tipo_pessoa,
            );
        }

        return array_values($porChave);
    }

    /**
     * O padrão segue `EscadaPlanos::ordinaria()` porque o flip de provider (`CONSULTAS_*_PROVIDER`)
     * move uma fonte entre grátis e paga — a suíte força 5 das sanções para a InfoSimples.
     *
     * @param  list<string>  $fontes
     * @return list<string>
     */
    private function padrao(array $fontes): array
    {
        return array_values(array_filter($fontes, fn (string $f) => EscadaPlanos::ordinaria($f)));
    }

    /** Matérias de certidão; `geral` = certidão única do órgão, `outras` = último fallback (guarda de cobertura). */
    private const MATERIAS = [
        'civel' => 'cível',
        'criminal' => 'criminal',
        'falencia' => 'de falência e insolvência',
        'eleitoral' => 'eleitoral',
        'trabalhista' => 'trabalhista',
        'execucao_fiscal' => 'de execução fiscal',
        'execucao_penal' => 'de execução penal',
        'execucao' => 'de execução',
        'juizado' => 'de juizado',
        'familia_sucessoes' => 'de família e sucessões',
        'geral' => 'geral',
        'outras' => 'de outras matérias',
    ];

    /** `tj*` → sigla da UF (`tjdft` → DF); tribunal federal, superior ou do trabalho fica sem UF. */
    private function ufDoTribunal(string $tribunal): ?string
    {
        if (! str_starts_with($tribunal, 'tj')) {
            return null;
        }

        return $tribunal === 'tjdft' ? 'DF' : strtoupper(substr($tribunal, 2));
    }

    /** Tribunal da certidão: segundo trecho da chave (`certidao_tjgo_*` → tjgo, `ceat_trt` → trt). */
    private function tribunalDaCertidao(string $chaveFonte): string
    {
        return explode('_', $chaveFonte)[1] ?? $chaveFonte;
    }

    /** Matéria pelo nome da chave; 1º e 2º grau ficam juntos. Sem trecho reconhecível: `geral` (chave sem sufixo) ou `outras`. */
    private function materiaDaCertidao(string $chaveFonte): string
    {
        $partes = explode('_', $chaveFonte);
        if ($partes[0] === 'ceat' || ($partes[1] ?? '') === 'mpt') {
            return 'trabalhista';
        }

        $trechos = array_slice($partes, 2);
        if ($trechos === []) {
            return 'geral';
        }
        if (in_array('execucao', $trechos, true)) {
            if (in_array('fiscal', $trechos, true)) {
                return 'execucao_fiscal';
            }
            if (in_array('penal', $trechos, true)) {
                return 'execucao_penal';
            }
        }
        foreach ($trechos as $trecho) {
            $materia = match ($trecho) {
                'civel' => 'civel',
                'criminal', 'crime', 'folha' => 'criminal',
                'falencia', 'falencias', 'insolvencia' => 'falencia',
                'eleitoral' => 'eleitoral',
                'familia', 'inventario', 'inventarios', 'interdicao', 'tutela', 'curatela', 'orfanologica' => 'familia_sucessoes',
                'geral' => 'geral',
                'fazendaria' => 'execucao_fiscal',
                'execucao' => 'execucao',
                default => null,
            };
            if ($materia !== null) {
                return $materia;
            }
        }

        // Matéria vence rito: juizado só vale quando a chave não nomeia matéria alguma.
        if (array_intersect($trechos, ['juizado', 'especial']) !== []) {
            return 'juizado';
        }

        return 'outras';
    }

    /** Tribunal da chave: tudo antes do primeiro `_` (tjba, trf4, tjdft...). */
    private function prefixo(string $chaveFonte): string
    {
        return explode('_', $chaveFonte, 2)[0];
    }
}
