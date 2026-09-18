<?php

namespace App\Console\Commands;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use Illuminate\Console\Command;

/**
 * Recon do TJBA — exercita `params()` → provider → `normalizar()`, o caminho inteiro do motor.
 *
 * 🔴 **É o smoke que faltava.** Os testes de unidade alimentam `normalizar()` com payload escrito à
 * mão a partir do que a API devolveu; eles provam que a fonte LÊ certo aquele formato, não que o
 * provider PRODUZ esse formato. Entre a medição e o produto ficavam sem prova o `Http::` real, o
 * `Origin`, a degradação de polo no `504`, o mapeamento do `400` e o `processos()` varrendo as
 * relações nas duas grafias. É a distância de [[feedback-rodar-a-sonda-nao-e-conferir]].
 *
 * A chamada à origem é REAL e GRATUITA (R$ 0, sem custas — ver
 * `docs/verticais/advocacia/certidoes-distribuicao-tjba.md`). ⚠️ Ela **emite certidão de verdade**
 * no tribunal, em nome do alvo informado: rodar só com alvo conhecido.
 *
 * Não cobra saldo e não persiste nada.
 */
class TjbaCertidoesSmokeCommand extends Command
{
    protected $signature = 'tjba:smoke
        {chave : certidao_tjba_civel|_falencia|_criminal|_criminal_2g|_juizado_civel (ou "todas")}
        {documento : CNPJ (14) ou CPF (11), só números}
        {razao_social : razão social ou nome, como deve sair impresso no documento}
        {--municipio=SALVADOR : município do alvo (a origem exige endereço)}
        {--uf=BA : UF do alvo}
        {--rg= : PF — número do RG}
        {--orgao= : PF — órgão expedidor (máx. 10 caracteres na origem)}
        {--nacionalidade=BRASILEIRO : PF}
        {--estado-civil=Solteiro : PF — vira CÓDIGO no provider}
        {--mae= : PF — nome da mãe}
        {--pai= : PF — nome do pai (a origem não exige)}';

    protected $description = 'Recon gratuito: roda params→provider→normalizar do TJBA sem cobrar saldo nem persistir. EMITE certidão real.';

    /** As nove que o catálogo publica. A criminal de juizado é só PF — ver o docblock dela. */
    private const TODAS = [
        'certidao_tjba_civel',
        'certidao_tjba_falencia',
        'certidao_tjba_criminal',
        'certidao_tjba_criminal_2g',
        'certidao_tjba_juizado_civel',
        'certidao_tjba_inventario',
        'certidao_tjba_interdicao',
        'certidao_tjba_eleitoral_2g',
        'certidao_tjba_juizado_criminal',
    ];

    public function handle(): int
    {
        $this->warn('Smoke: NÃO cobra saldo, NÃO persiste — mas EMITE certidão real no TJBA (custo R$ 0).');

        $documento = preg_replace('/[^A-Za-z0-9]/', '', (string) $this->argument('documento'));

        if (! in_array(strlen($documento), [11, 14], true)) {
            $this->error('documento deve ter 11 (CPF) ou 14 (CNPJ) caracteres.');

            return self::FAILURE;
        }

        $pf = strlen($documento) === 11;

        $pedida = (string) $this->argument('chave');
        $chaves = $pedida === 'todas' ? self::TODAS : [$pedida];

        foreach ($chaves as $chave) {
            if (! in_array($chave, self::TODAS, true)) {
                $this->error("chave desconhecida: {$chave}");

                return self::FAILURE;
            }
        }

        $alvo = [
            'documento' => strtoupper($documento),
            'cnpj' => $pf ? null : strtoupper($documento),
            'cpf' => $pf ? $documento : null,
            'tipo_pessoa' => $pf ? 'PF' : 'PJ',
            'nome' => (string) $this->argument('razao_social'),
            'razao_social' => (string) $this->argument('razao_social'),
            'municipio' => (string) $this->option('municipio'),
            'uf' => strtoupper((string) $this->option('uf')),
            'rg' => (string) $this->option('rg'),
            'orgao_expedidor' => (string) $this->option('orgao'),
            'nacionalidade' => (string) $this->option('nacionalidade'),
            'estado_civil' => (string) $this->option('estado-civil'),
            'nome_mae' => (string) $this->option('mae'),
            'nome_pai' => (string) $this->option('pai'),
        ];

        $falhou = false;

        foreach ($chaves as $chave) {
            $falhou = $this->rodar($chave, $alvo) || $falhou;
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }

    /** @return bool true quando o desfecho é falha */
    private function rodar(string $chave, array $alvo): bool
    {
        $fonte = $this->fonte($chave);

        if ($fonte === null) {
            $this->error("{$chave}: não está no FonteRegistry — registrada pela metade?");

            return true;
        }

        $this->newLine();
        $this->line("━━━ {$chave} ━━━");

        // O gate do produto, exercido como o motor o exerce: alvo que não passa aqui nunca chega
        // à origem, e o motivo é o que o comprador leria.
        if (! $fonte->aplicavelPara($alvo)) {
            $this->warn('aplicavelPara = false — a fonte não chamaria a origem.');
            $this->line('motivo: '.$fonte->foraDeCobertura($alvo));

            return true;
        }

        $params = $fonte->params($alvo);
        $this->line('params: '.json_encode($params, JSON_UNESCAPED_UNICODE));

        $t0 = microtime(true);
        $resp = app(TjbaCertidoesProvider::class)->consultar($fonte->slugPara($alvo), $params);
        $dt = round(microtime(true) - $t0, 1);

        $this->line("provider: status={$resp->status} http={$resp->httpCode} "
            .'billable='.var_export($resp->billable, true)
            .' origemRespondeu='.var_export($resp->origemRespondeu, true)." ({$dt}s)");

        if ($resp->mensagem !== null) {
            $this->line('mensagem: '.$resp->mensagem);
        }

        $bruto = (array) ($resp->raw['data'][0] ?? []);
        if (($bruto['documento_estado'] ?? null) !== null) {
            $this->line('documento oficial: '.$bruto['documento_estado']
                .(filled($bruto['arquivo_rpa'] ?? null) ? ' → '.$bruto['arquivo_rpa'] : '')
                .(filled($bruto['documento_divergencia'] ?? null) ? ' — '.$bruto['documento_divergencia'] : ''));
        }

        $bloco = $fonte->normalizar($resp->raw, $resp->status)[$chave] ?? [];

        $this->line('normalizado: status='.($bloco['status'] ?? '—')
            .' nada_consta='.var_export($bloco['nada_consta'] ?? null, true)
            .' certidao='.($bloco['certidao_codigo'] ?? '—')
            .' processos='.($bloco['quantidade_processos'] ?? '—')
            .' validade='.($bloco['data_validade'] ?? '—'));

        if (! empty($bloco['comprovante_pendente'])) {
            $this->warn('PDF a caminho — no motor, o BaixarDocumentoTjbaJob o busca (este smoke não despacha job).');
        }

        if (filled($bloco['comprovante_indisponivel'] ?? null)) {
            $this->warn('sem PDF: '.$bloco['comprovante_indisponivel']);
        }

        if (($bloco['certidao_url_verificacao'] ?? null) !== null) {
            $this->line('conferir em: '.$bloco['certidao_url_verificacao']);
        }

        $this->line('card: '.($bloco['mensagem'] ?? '—'));

        // A positiva precisa MOSTRAR o que consta — se a relação vier vazia, o bloco já virou
        // INDETERMINADO e é isso que se quer ver aqui.
        foreach (array_slice((array) ($bloco['processos'] ?? []), 0, 3) as $i => $p) {
            $this->line("  [{$i}] ".json_encode($p, JSON_UNESCAPED_UNICODE));
        }

        return in_array($resp->status, ['retry', 'fatal'], true);
    }

    private function fonte(string $chave): ?Fonte
    {
        foreach (app(FonteRegistry::class)->todas() as $fonte) {
            if ($fonte->chave() === $chave) {
                return $fonte;
            }
        }

        return null;
    }
}
