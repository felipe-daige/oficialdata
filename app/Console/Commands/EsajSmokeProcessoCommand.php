<?php

namespace App\Console\Commands;

use App\Services\Consultas\ProviderResolver;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Console\Command;

/**
 * Sonda de LEITURA da consulta processual gratuita: pergunta ao portal público o que ele sabe de
 * UM processo e imprime o resultado cru.
 *
 * Existe porque testar pela tela custa dinheiro do usuário — `MonitorarProcessoService::ativar()`
 * cria a assinatura e a varredura debita `CobrancaMonitoramento`. Este comando faz a MESMA
 * chamada que a varredura faria e para antes disso: **não debita saldo, não grava processo, não
 * cria assinatura**. É o jeito de conferir cobertura sem comprometer conta nem acervo.
 *
 *   php artisan esaj:smoke 1053114-06.2015.8.26.0002
 *   php artisan esaj:smoke 2210819-07.2025.8.26.0000 --grau=2
 *
 * A fonte é escolhida pelo `TribunalRouter`, igual à varredura de verdade — então o comando
 * também responde "quem atenderia este número, e por quanto". Se sair uma fonte paga, o comando
 * RECUSA: sonda que cobra do provedor sem passar pelo lote é despesa invisível. Use
 * `--permitir-paga` quando a comparação com a paga for justamente o que se quer medir.
 *
 * ⚠️ A porta do eproc (números `4xxxxxxx` do TJSP) resolve Turnstile no CapSolver e custa
 * ~R$ 0,01 por chamada — despesa nossa, não do usuário. O preço real vem impresso em `preço`.
 */
class EsajSmokeProcessoCommand extends Command
{
    protected $signature = 'esaj:smoke {numero : número CNJ, com ou sem pontuação}'
        .' {--grau= : 1 ou 2 (padrão: deduzido do número)}'
        .' {--permitir-paga : segue mesmo se o roteador escolher uma fonte que cobra do provedor}'
        .' {--json : imprime o processo cru em JSON em vez do resumo}'
        .' {--chave= : chave de acesso do eproc (abre o processo INTEIRO — ver §chave no doc)}';

    protected $description = 'Consulta UM processo na fonte pública gratuita e imprime o que voltou — sem cobrar saldo nem persistir';

    public function handle(TribunalRouter $router, ProviderResolver $providers): int
    {
        $numero = preg_replace('/\D/', '', (string) $this->argument('numero'));

        if (strlen((string) $numero) !== 20) {
            $this->error('Número CNJ precisa de 20 dígitos.');

            return self::FAILURE;
        }

        $grau = $this->option('grau') !== null ? (int) $this->option('grau') : null;
        $fonte = $router->resolver($numero, $grau);

        if (! $fonte) {
            $this->error('Sem cobertura: '.($router->motivoNaoCobre($numero, $grau) ?? 'motivo não declarado'));

            return self::FAILURE;
        }

        $this->line(sprintf('fonte....: <info>%s</info> (provider %s, custo do provedor R$ %.2f)',
            $fonte->chave(), $fonte->provider(), $fonte->custoCreditos()));

        if ($fonte->custoCreditos() > 0 && ! $this->option('permitir-paga')) {
            $this->error('Esta fonte cobra do provedor. Rode com --permitir-paga se a despesa for intencional.');

            return self::FAILURE;
        }

        $alvo = array_filter([
            'processo' => $numero,
            // A chave é a autorização do cliente para ler o feito inteiro no eproc. Aqui ela entra
            // por opção justamente para PROVAR o caminho antes de ligar o gate em produção.
            'eproc_chave' => (string) ($this->option('chave') ?? ''),
        ]);

        if (($this->option('chave') ?? '') !== '' && ! config('consultas.providers.esaj.chave_eproc_habilitada', false)) {
            $this->warn('⚠️  A consulta por chave está DESLIGADA em `consultas.providers.esaj.chave_eproc_habilitada`.');
            $this->warn('   Rode com ESAJ_CHAVE_EPROC_HABILITADA=true para medir o caminho antes de ligá-lo para valer.');
        }
        $inicio = microtime(true);
        $resposta = $providers->resolver($fonte->provider())->consultar($fonte->slugPara($alvo), $fonte->params($alvo));
        $ms = (microtime(true) - $inicio) * 1000;

        $this->line(sprintf('resposta.: <info>%s</info>  http=%s  preço=R$ %.2f  %.0f ms',
            $resposta->status, $resposta->httpCode, $resposta->price, $ms));

        if ($resposta->mensagem) {
            $this->line('mensagem.: '.$resposta->mensagem);
        }

        $processo = $resposta->raw['data'][0]['processos'][0] ?? null;

        if (! $processo) {
            $this->line('A origem não devolveu ficha — o desfecho está na mensagem acima.');

            return self::SUCCESS;
        }

        if ($this->option('json')) {
            $this->line(json_encode($processo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        // ⚠️ O NÚMERO vem pela chave que a FONTE declara, não por `processo` fixo: o e-SAJ grava
        // `processo`, o PJe e a `pje-consulta-api` gravam `numero_processo`. Cravar uma delas fazia
        // a sonda imprimir a ficha inteira sem dizer de que processo ela é.
        // `array_unique`: no e-SAJ a chave declarada JÁ é `processo`, e sem isto o número sai duas
        // vezes na mesma sonda.
        foreach (array_unique([$fonte->chaveNumeroNoRegistro(), 'processo', 'classe', 'assunto',
            'foro', 'vara', 'juiz', 'valor_acao', 'area', 'orgao_julgador', 'data_distribuicao',
            'distribuicao', 'situacao', 'tipo_incidente', 'processo_principal', 'janela_movimentacoes']) as $campo) {
            if (! empty($processo[$campo])) {
                $this->line(sprintf('%-19s: %s', $campo, $processo[$campo]));
            }
        }

        foreach (($processo['partes_rotulos'] ?? []) as $rotulo) {
            $this->line(sprintf('parte %-13s: %s', $rotulo, $this->resumo((string) ($processo[$rotulo] ?? ''))));
        }

        /*
         * 🔴 Pelo CONTRATO (`movimentacoesDe`), não pela chave crua.
         *
         * `ultimas_movimentacoes` é a grafia do e-SAJ; o PJe e a `pje-consulta-api` gravam em
         * `movimentacoes`. Lendo a chave fixa, esta sonda imprimia **`movimentações: 0` num
         * processo com 151** — número errado com cara de resposta boa, no comando que existe
         * justamente para conferir cobertura. A persistência sempre usou o contrato
         * (`PersistenciaProcessos`), então o dado gravado estava certo e só a sonda mentia.
         */
        $movimentacoes = $fonte->movimentacoesDe($processo);
        $this->line(sprintf('movimentações......: <info>%d</info>', count($movimentacoes)));

        foreach (array_slice($movimentacoes, 0, (int) ($this->option('verbose') ? 20 : 3)) as $ato) {
            $this->line(sprintf('   %s  %s', $ato['data'] ?? '?', $this->resumo(
                trim((string) ($ato['texto'] ?? '')).' '.trim((string) ($ato['teor'] ?? ''))
            )));
        }

        foreach (['peticoes_diversas', 'incidentes', 'apensos', 'audiencias', 'historico_classes'] as $bloco) {
            if (! empty($processo[$bloco])) {
                $this->line(sprintf('%-19s: %d linha(s) — %s', $bloco, count($processo[$bloco]),
                    json_encode($processo[$bloco][0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
            }
        }

        return self::SUCCESS;
    }

    /** Uma linha só: o portal escreve o teor do ato inteiro dentro da célula. */
    private function resumo(string $texto): string
    {
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''), 0, 110, '…');
    }
}
