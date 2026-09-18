<?php

namespace App\Console\Commands;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use App\Support\Documento;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Kit da conferência humana de uma fonte de tribunal — o instrumento do protocolo em
 * `docs/verticais/advocacia/conferencia-tribunais.md`.
 *
 * ## O buraco que ele tapa
 *
 * Das 16 fontes de tribunal com leitura PRÓPRIA, só o TJSP passou por conferência de perto (o censo
 * de 99 processos em `tests/Unit/Advocacia/EsajCoberturaTjspTest.php`) — e lá **3 dos 5 desfechos
 * estavam errados**, nenhum levantando erro. As outras herdaram a confiança por serem o mesmo
 * motor, que é justamente a premissa falsa: cada instalação de e-SAJ e de PJe tem versão, campos,
 * texto de vazio e paginação próprios.
 *
 *   php artisan consulta:conferir-tribunal tjal_esaj_segundo_grau --cnpj=60701190000104
 *   php artisan consulta:conferir-tribunal trf6_eproc_processos --cnpj=02558157000162 --salvar
 *
 * ## O que ele imprime, e por que cada parte existe
 *
 * 1. **A receita manual** — URL, campo e valor exatos para o humano repetir a MESMA busca no
 *    portal. 🔴 Sem ela a divergência é ambígua: não se sabe se o leitor errou ou se a busca foi
 *    outra. É a peça que transforma "achei estranho" em prova.
 * 2. **O confronto de cobertura** — total declarado pela ORIGEM × registros entregues × o que a
 *    tela diz. Paginação silenciosa é falso "nada consta" com outro disfarce.
 * 3. **A tabela de conferência**, com coluna vazia para marcar.
 *
 * ## Custo
 *
 * 🔴 **RECUSA fonte que cobra do provedor**, salvo `--permitir-paga`. Sonda que chama origem paga
 * fora do lote é despesa invisível: não passa por saldo, nem por lote, nem por `provedor_custos`.
 * Mesma disciplina do {@see EsajSmokeProcessoCommand}. Nos portais públicos (e-SAJ, PJe) a corrida
 * é R$ 0,00.
 *
 * ⚠️ **Não debita saldo, não persiste, não cria lote** — como toda sonda. E, ao contrário do
 * `consulta:smoke-fonte`, aqui não há risco de pedido órfão: fonte de tribunal com ATO na origem
 * (certidão de 2 etapas) não é de leitura e o comando a recusa por não ser `FonteProcessual`.
 */
class ConferirTribunalCommand extends Command
{
    protected $signature = 'consulta:conferir-tribunal {fonte : chave da fonte (ex.: tjal_esaj_segundo_grau)}'
        .' {--cnpj= : CNPJ do alvo}'
        .' {--cpf= : CPF do alvo}'
        .' {--pagina=1 : página da relação}'
        .' {--salvar : grava o JSON cru em assets-privados/conferencias/ (binário nunca vai para docs/)}'
        .' {--permitir-paga : segue mesmo se a fonte cobrar do provedor}';

    protected $description = 'Roda uma fonte de tribunal e imprime o que o cliente veria + a receita para conferir no portal';

    public function handle(FonteRegistry $registry, ProviderResolver $resolver): int
    {
        $chave = (string) $this->argument('fonte');
        $fonte = $registry->get($chave);

        if ($fonte === null) {
            $this->error("Fonte '{$chave}' não está registrada.");

            return self::FAILURE;
        }

        $custo = $fonte->custoCreditos();

        if ($custo > 0 && ! $this->option('permitir-paga')) {
            $this->error("A fonte '{$chave}' cobra do provedor (R$ ".number_format($custo, 2, ',', '.').').');
            $this->line('Use --permitir-paga se a comparação com a paga for justamente o objetivo.');

            return self::FAILURE;
        }

        $cnpj = Documento::normalizar((string) $this->option('cnpj'));
        $cpf = preg_replace('/\D/', '', (string) $this->option('cpf'));
        $documento = $cnpj !== '' ? $cnpj : (string) $cpf;

        if ($documento === '') {
            $this->error('Informe --cnpj ou --cpf. A conferência precisa de um alvo LOCAL do tribunal:');
            $this->line('alvo de outro estado devolve vazio dos dois lados e a conferência passa sem provar nada.');

            return self::FAILURE;
        }

        $alvo = [
            'tipo_pessoa' => $cnpj !== '' ? 'PJ' : 'PF',
            'documento' => $documento,
            $cnpj !== '' ? 'cnpj' : 'cpf' => $documento,
            'pagina' => (int) $this->option('pagina'),
        ];

        $this->receita($fonte, $documento);

        $provider = $resolver->resolver($fonte->provider());
        $resposta = $provider->consultar($fonte->slugPara($alvo), $fonte->params($alvo));

        // 🔴 Falha TÉCNICA não é vazio, e num instrumento de conferência confundir os dois é fatal:
        // o kit passaria a produzir veredito falso sobre a fonte que audita. Achado na primeira
        // replicação (2026-09-10), quando o TJSP devolveu `retry` e a tabela dizia "SEM REGISTROS".
        if (! in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)) {
            $this->newLine();
            $this->error("── A CONSULTA NÃO COMPLETOU (status: {$resposta->status}) ──");
            $this->line('  Isto NÃO é "nada consta": a origem não respondeu o suficiente para afirmar coisa alguma.');
            $this->line('  '.($resposta->mensagem ?? 'Sem mensagem da origem.'));
            $this->line('  Repita a corrida antes de concluir qualquer coisa sobre esta fonte.');
            $this->newLine();

            return self::FAILURE;
        }

        $bloco = $fonte->normalizar($resposta->raw, $resposta->status);
        $dados = $bloco[$fonte->chave()] ?? $bloco;

        $this->cobertura($resposta->status, $dados);
        $this->tabela($dados);

        if ($this->option('salvar')) {
            $this->salvar($chave, $documento, $resposta->raw);
        }

        return self::SUCCESS;
    }

    /**
     * A receita para o humano repetir a busca no portal — derivada da CONFIG, não escrita à mão.
     *
     * 🔴 Vale só para o e-SAJ hoje: é a família com 10 das 16 fontes, e a única cujo endereço de
     * busca é montável sem sessão. PJe e eproc passam por formulário com estado, então a receita
     * ali é o caminho do menu, não uma URL.
     */
    private function receita(Fonte $fonte, string $documento): void
    {
        $this->newLine();
        $this->line('── RECEITA MANUAL — repita ESTA busca no portal ──');

        [$base, $caderno] = $this->portalDaFonte($fonte);

        if ($base === null) {
            $this->line("  Origem: {$fonte->provider()} (formulário com sessão — abra pelo menu do portal)");
            $this->line("  Busque por documento da parte: {$documento}");
            $this->newLine();

            return;
        }

        $this->line("  1. Abra   {$base}/{$caderno}/open.do");
        $this->line('  2. Combo  "Documento da Parte"');
        $this->line("  3. Cole   {$documento}");
        $this->newLine();
    }

    /**
     * `[base, caderno]` do e-SAJ, ou `[null, null]` em qualquer outra origem.
     *
     * Lê a config diretamente em vez de pedir ao `EsajProvider`: abrir a resolução dele para um
     * comando de sonda seria alargar a superfície pública de um provider por conveniência.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function portalDaFonte(Fonte $fonte): array
    {
        $partes = explode('/', trim($fonte->slug(), '/'));

        if (($partes[0] ?? '') !== 'esaj' || count($partes) < 3) {
            return [null, null];
        }

        $portal = config("consultas.providers.esaj.portais.{$partes[1]}");
        $base = is_array($portal) ? (string) ($portal['url'] ?? '') : (string) $portal;

        if ($base === '') {
            return [null, null];
        }

        // O caminho NEM SEMPRE é `cpopg`/`cposg`: o SAJ6 renomeou o 2º grau para `cposg5` (TJAL,
        // TJAC, TJCE, TJMS) e `cposgcr` (TJAM). Quem sabe é o mapa `cadernos` da config.
        $padrao = $partes[2] === 'segundo-grau' ? 'cposg' : 'cpopg';
        $caderno = is_array($portal)
            ? (string) (($portal['cadernos'][$partes[2]] ?? null) ?: $padrao)
            : $padrao;

        return [rtrim($base, '/'), $caderno];
    }

    /**
     * A pergunta 1 do protocolo: o que a origem DECLARA contra o que entregamos.
     *
     * @param  array<string, mixed>  $dados
     */
    private function cobertura(string $status, array $dados): void
    {
        $entregues = count($dados['registros'] ?? []);
        $total = $dados['total_registros'] ?? 0;

        $this->line('── COBERTURA ──');
        $this->line("  status da fonte     : {$status} / ".($dados['status'] ?? '?'));
        $this->line("  origem declara      : {$total}");
        $this->line("  entregues nesta pág.: {$entregues}");
        $this->line('  página              : '.($dados['pagina_atual'] ?? '?').' de '.($dados['total_paginas'] ?? '?'));
        $this->line('  avisa que há mais?  : '.(($dados['tem_mais_paginas'] ?? false) ? 'sim' : 'NÃO'));
        $this->line('  mensagem ao cliente : '.($dados['mensagem'] ?? '(vazia)'));

        // 🔴 O confronto que denuncia paginação silenciosa: declarar 456 e entregar 25 sem avisar
        // é o falso "nada consta" com outro disfarce.
        if ((int) $total > $entregues && ! ($dados['tem_mais_paginas'] ?? false)) {
            $this->newLine();
            $this->error('  ⚠️  A origem declara mais do que foi entregue e a linha NÃO avisa que há mais páginas.');
        }

        $this->newLine();
    }

    /** @param array<string, mixed> $dados */
    private function tabela(array $dados): void
    {
        $registros = $dados['registros'] ?? [];

        if ($registros === []) {
            $this->line('── SEM REGISTROS ──');
            $this->line('  Confira no portal se ele também diz que nada consta. Vazio × vazio com alvo de');
            $this->line('  OUTRO estado não prova nada — o alvo precisa ser local do tribunal.');
            $this->newLine();

            return;
        }

        $this->line('── CONFERIR NO PORTAL (marque ✅/❌ em cada linha) ──');

        $this->table(
            ['#', 'processo', 'classe', 'órgão / vara', 'partes', 'ok?'],
            collect($registros)->take(25)->values()->map(fn (array $l, int $i) => [
                $i + 1,
                (string) ($l['processo'] ?? '-'),
                mb_strimwidth((string) ($l['classe'] ?? '-'), 0, 28, '…'),
                mb_strimwidth((string) ($l['vara'] ?? $l['foro'] ?? '-'), 0, 24, '…'),
                mb_strimwidth((string) ($l['partes'] ?? '—'), 0, 46, '…'),
                '',
            ])->all(),
        );
    }

    /**
     * ⚠️ Fora de `docs/`, que é 100% markdown por regra do projeto. O material cru da conferência é
     * evidência, e evidência mora em `assets-privados/`.
     *
     * @param  array<string, mixed>  $raw
     */
    private function salvar(string $chave, string $documento, array $raw): void
    {
        $dir = base_path('assets-privados/conferencias/'.$chave);
        File::ensureDirectoryExists($dir);

        $caminho = $dir.'/'.now()->format('Ymd-His')."-{$documento}.json";
        File::put($caminho, json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->line("  Cru salvo em: {$caminho}");
    }
}
