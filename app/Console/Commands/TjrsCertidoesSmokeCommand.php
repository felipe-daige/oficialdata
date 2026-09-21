<?php

namespace App\Console\Commands;

use App\Services\Consultas\Inbox\CertidaoPdf;
use App\Services\Consultas\Providers\TjrsCertidoesProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Recon do TJRS — exercita o PROVIDER real contra `www.tjrs.jus.br/proc/alvara/`, em qualquer um
 * dos 12 documentos do formulário, inclusive os que ainda não viraram `Fonte`.
 *
 * 🔴 **É por isso que ele fala com o provider, e não com a `Fonte`**: o `tjba:smoke` roda
 * `params()→provider→normalizar()` porque lá as nove fontes existem. Aqui o objetivo é MEDIR o
 * documento antes de decidir se ele vira produto — a `Fonte` é o que vem depois da medição.
 *
 * A chamada é REAL e GRATUITA (R$ 0 — três requisições HTTP, sem captcha, login ou certificado).
 * ⚠️ Ela **emite certidão de verdade** no tribunal, em nome do alvo informado: rodar só com alvo
 * conhecido. Não cobra saldo e não persiste nada.
 *
 * Medição e desfechos: `docs/verticais/advocacia/certidoes-distribuicao-tjrs.md`.
 */
class TjrsCertidoesSmokeCommand extends Command
{
    protected $signature = 'tjrs:smoke
        {tipo : tipoDocumento do formulário (0..11) ou "todos"}
        {documento : CNPJ (14) ou CPF (11), só números}
        {nome : razão social ou nome, EXATO — é a chave da pesquisa no TJRS}
        {--endereco= : logradouro + número (o formulário exige para 1º grau)}
        {--sexo=M : PF — M|F}
        {--mae= : PF — nome da mãe}
        {--pai= : PF — nome do pai (a origem não exige)}
        {--nascimento= : PF — dd/mm/aaaa}
        {--rg= : PF — número do RG (máx. 13)}
        {--orgao= : PF — órgão expedidor (máx. 3 na origem: "SSP")}
        {--uf-rg= : PF — UF do RG}
        {--nacionalidade= : PF — CÓDIGO (1 = Brasileiro). Vazio = não enviar}
        {--estado-civil= : PF — CÓDIGO (1 = Solteiro, 2 = Casado). Vazio = não enviar}
        {--dir=assets-privados/tjrs-smoke : onde salvar os PDFs emitidos}';

    protected $description = 'Recon gratuito: emite certidão real do TJRS por tipoDocumento, sem cobrar saldo nem persistir.';

    /** Os 12 documentos vivos do `<select id="tipoDocumento">`, medidos em 2026-09-21. */
    private const DOCUMENTOS = [
        '0' => 'Alvará de Folha Corrida',
        '1' => 'Criminal de 2º Grau (LC 135/2010)',
        '2' => 'Criminal Negativa (1º grau)',
        '3' => 'Cível Negativa 1º Grau',
        '4' => 'Cível 1º Grau — Família e Sucessões',
        '5' => 'Cível 1º Grau — Orfanológica',
        '6' => 'Cível 1º Grau — Insolvência civil',
        '7' => 'Cível 1º Grau — Falência',
        '8' => 'Cível 1º Grau — Execuções Patrimoniais',
        '9' => 'Cível 1º Grau — Execuções Fiscais',
        '10' => 'Cível de 2º Grau (LC 135/2010)',
        '11' => 'Quantitativo de Serventias (não é certidão de parte)',
    ];

    public function handle(TjrsCertidoesProvider $provider): int
    {
        $this->warn('Smoke: NÃO cobra saldo, NÃO persiste — mas EMITE certidão real no TJRS (custo R$ 0).');

        $documento = preg_replace('/[^A-Za-z0-9]/', '', (string) $this->argument('documento'));

        if (! in_array(strlen((string) $documento), [11, 14], true)) {
            $this->error('documento deve ter 11 (CPF) ou 14 (CNPJ) caracteres.');

            return self::FAILURE;
        }

        $pedido = (string) $this->argument('tipo');
        $tipos = $pedido === 'todos' ? array_keys(self::DOCUMENTOS) : [$pedido];

        foreach ($tipos as $tipo) {
            if (! array_key_exists($tipo, self::DOCUMENTOS)) {
                $this->error("tipo desconhecido: {$tipo} (0..11 ou 'todos')");

                return self::FAILURE;
            }
        }

        $pf = strlen((string) $documento) === 11;
        $dir = rtrim((string) $this->option('dir'), '/');
        File::ensureDirectoryExists($dir);

        $this->line(sprintf(
            '<info>Alvo:</info> %s (%s) · <info>nome:</info> %s',
            $documento, $pf ? 'PF' : 'PJ', (string) $this->argument('nome'),
        ));

        foreach ($tipos as $tipo) {
            $this->rodar($provider, $tipo, (string) $documento, $pf, $dir);
        }

        $this->newLine();
        $this->info("PDFs emitidos em {$dir}/");

        return self::SUCCESS;
    }

    private function rodar(TjrsCertidoesProvider $provider, string $tipo, string $documento, bool $pf, string $dir): void
    {
        $this->newLine();
        $this->line("━━━ tipo {$tipo} · ".self::DOCUMENTOS[$tipo].' ━━━');

        $params = [
            'tipo_documento' => $tipo,
            'tipo_pessoa' => $pf ? 'PF' : 'PJ',
            'documento' => $documento,
            'nome' => (string) $this->argument('nome'),
            'endereco' => (string) $this->option('endereco'),
            'sexo' => (string) $this->option('sexo'),
            'nome_mae' => (string) $this->option('mae'),
            'nome_pai' => (string) $this->option('pai'),
            'data_nascimento' => (string) $this->option('nascimento'),
            'rg' => (string) $this->option('rg'),
            'orgao_expedidor' => (string) $this->option('orgao'),
            'uf_rg' => (string) $this->option('uf-rg'),
            'nacionalidade' => (string) $this->option('nacionalidade'),
            'estado_civil' => (string) $this->option('estado-civil'),
        ];

        $inicio = microtime(true);
        $r = $provider->consultar('tjrs-certidoes/emitir', $params);
        $ms = (int) ((microtime(true) - $inicio) * 1000);

        $this->line(sprintf('status: <comment>%s</comment> · %d ms', $r->status, $ms));

        if ($r->status !== 'sucesso') {
            $this->line('recado da origem: '.trim((string) ($r->mensagem ?? (array_filter((array) ($r->raw['errors'] ?? []))[0] ?? '—'))));

            return;
        }

        $dados = (array) ($r->raw['data'][0] ?? []);
        $pdf = base64_decode((string) ($dados['comprovante_bytes_base64'] ?? ''), true) ?: '';
        $arquivo = sprintf('%s/tipo-%s-%s-%s.pdf', $dir, $tipo, $pf ? 'pf' : 'pj', $documento);

        if ($pdf !== '') {
            File::put($arquivo, $pdf);
        }

        $this->line('natureza no PDF: <info>'.($dados['natureza'] ?? '(não declarada)').'</info>');
        $this->line(sprintf(
            'nada_consta: %s · código: %s · emissão: %s · validade: %s dias · doc impresso: %s',
            var_export($dados['nada_consta'] ?? null, true),
            $dados['certidao_codigo'] ?? '—',
            $dados['emissao_data'] ?? '—',
            $dados['validade_dias'] ?? '—',
            $dados['documento_certidao'] ?? '—',
        ));

        if ($pdf === '') {
            return;
        }

        $this->line('PDF: '.strlen($pdf).' bytes → '.$arquivo);

        // O corpo do documento, que é quem diz o que foi pesquisado — o TÍTULO repete entre
        // documentos diferentes (cível e falência têm o mesmo), e foi por isso que `natureza()`
        // nasceu. Sem ler isto não há como escrever a conferência da fonte nova.
        $this->line('<comment>corpo:</comment> '.mb_substr($this->textoDoPdf($pdf), 0, 900));
    }

    /** O texto do PDF como a `CertidaoTjrsDocumento` o lê — WinAnsi, e com as palavras coladas. */
    private function textoDoPdf(string $pdf): string
    {
        $bruto = CertidaoPdf::de($pdf)->texto();
        $utf8 = mb_check_encoding($bruto, 'UTF-8')
            ? $bruto
            : (string) mb_convert_encoding($bruto, 'UTF-8', 'Windows-1252');

        return trim((string) preg_replace('/\s+/u', ' ', $utf8));
    }
}
