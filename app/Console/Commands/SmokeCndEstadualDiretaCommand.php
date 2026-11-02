<?php

namespace App\Console\Commands;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\ProviderResolver;
use App\Support\Documento;
use Illuminate\Console\Command;

/**
 * Smoke do caminho PRÓPRIO de CND estadual de uma UF — o ato de homologação, fora do fluxo de venda.
 *
 * 🔴 **Existe porque o `consulta:smoke-fonte` não alcança estas fontes.** Ele resolve a fonte pelo
 * `FonteRegistry`, e as diretas estaduais ficam de propósito FORA dele (quem as devolve é o
 * `CaminhoDiretoResolver`, por UF). Pedir `cnd_estadual --uf=MS` lá dentro cairia na InfoSimples e
 * gastaria R$ 0,24 para testar justamente o caminho que existe para não gastar.
 *
 * 🔴 **CONSULTAR É EMITIR.** Cada execução com `--confirmo` gera certidão real, em nome do alvo.
 * Sem a flag, o comando só MOSTRA o que faria e sai — é o padrão, de propósito.
 *
 * Não cobra saldo, não persiste no banco e não mexe em gate nenhum: o que ele faz é chamar o
 * provider, cronometrar, salvar o documento em disco e imprimir o bloco normalizado. O gate
 * (`advocacia.fontes_publicas_liberadas`) é ignorado aqui — a homologação é o que vem ANTES dele.
 */
class SmokeCndEstadualDiretaCommand extends Command
{
    protected $signature = 'cnd-estadual:smoke-direta {uf : sigla da UF (ex.: MS)}'
        .' {--cnpj= : CNPJ do alvo (14 dígitos)}'
        .' {--cpf= : CPF do alvo (11 dígitos)}'
        .' {--ie= : inscrição estadual, onde a origem aceitar}'
        .' {--confirmo : executa de verdade — SEM esta flag o comando só mostra o que faria}';

    protected $description = 'Emite a CND estadual pelo caminho próprio de uma UF (ato real) e mede tempo, desfecho e custo.';

    public function handle(CaminhoDiretoResolver $resolver, ProviderResolver $providers): int
    {
        $uf = strtoupper(trim((string) $this->argument('uf')));
        $documento = Documento::normalizar((string) ($this->option('cnpj') ?: $this->option('cpf') ?: '')) ?? '';

        if ($documento === '') {
            $this->error('Informe --cnpj= ou --cpf=.');

            return self::FAILURE;
        }

        $alvo = array_filter([
            'uf' => $uf,
            'documento' => $documento,
            'cnpj' => strlen($documento) === 14 ? $documento : null,
            'cpf' => strlen($documento) === 11 ? $documento : null,
            'inscricao_estadual' => (string) $this->option('ie') ?: null,
        ]);

        // A MESMA troca de instância que o job faz — mas sem o gate, que aqui ainda não existe.
        $fonte = $resolver->efetiva(new CndEstadualFonte, $alvo);

        if ($fonte instanceof CndEstadualFonte) {
            $fonte = $this->diretaFechada($uf, $alvo);
        }

        if ($fonte === null) {
            $this->error("Não há caminho próprio de CND estadual para {$uf}.");

            return self::FAILURE;
        }

        $params = $fonte->params($alvo);

        $this->warn('⚠️  ATO REAL: isto EMITE uma certidão em nome do alvo, na origem. Não cobra saldo e não persiste.');
        $this->line("UF: {$uf} | fonte: ".class_basename($fonte)." | provider: {$fonte->provider()} | slug: {$fonte->slugPara($alvo)}");
        $this->line('params: '.json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (! $this->option('confirmo')) {
            $this->info('Nada foi enviado. Repita com --confirmo para executar o ato.');

            return self::SUCCESS;
        }

        $inicio = microtime(true);
        $resposta = $providers->resolver($fonte->provider())->consultar($fonte->slugPara($alvo), $params);
        $segundos = round(microtime(true) - $inicio, 2);

        $raw = $resposta->raw;
        $pdf = $raw['certidao_pdf_base64'] ?? null;
        unset($raw['certidao_pdf_base64']);

        $this->newLine();
        $this->line("status: {$resposta->status} | HTTP {$resposta->httpCode} | tempo: {$segundos}s"
            .' | gasto nosso: R$ '.number_format((float) ($resposta->price ?? 0), 4, ',', '.'));

        if (($resposta->mensagem ?? '') !== '') {
            $this->line("mensagem: {$resposta->mensagem}");
        }

        $this->line('raw: '.json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        if ($resposta->status === 'sucesso') {
            $bloco = $fonte->normalizar($raw + ['certidao_pdf_base64' => $pdf])[$fonte->chave()] ?? [];
            unset($bloco['comprovante_bytes_base64']);
            $this->line('bloco: '.json_encode($bloco, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }

        if (is_string($pdf) && $pdf !== '') {
            $destino = storage_path('app/smoke-cnd-estadual');
            @mkdir($destino, 0775, true);
            $arquivo = $destino.'/'.strtolower($uf).'-'.$documento.'-'.now()->format('Ymd-His').'.pdf';
            file_put_contents($arquivo, base64_decode($pdf));
            $this->info("documento: {$arquivo} (".filesize($arquivo).' bytes)');
            $this->line('Copie para a evidência privada e registre no ledger do órgão.');
        }

        return $resposta->status === 'sucesso' ? self::SUCCESS : self::FAILURE;
    }

    /**
     * A direta da UF mesmo com o gate FECHADO — que é o caso normal durante a homologação: o gate
     * só abre depois deste ato. Vale só para as diretas de portal, que declaram `UF`.
     */
    private function diretaFechada(string $uf, array $alvo): ?\App\Services\Consultas\Contracts\Fonte
    {
        foreach ([
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaGoFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaBaFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMsFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMtFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMaFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPrFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaApFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPeFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPbFonte::class,
            \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRsFonte::class,
        ] as $classe) {
            if ($classe::UF === $uf) {
                $fonte = new $classe;

                return $fonte->aplicavelPara($alvo) ? $fonte : null;
            }
        }

        return null;
    }
}
