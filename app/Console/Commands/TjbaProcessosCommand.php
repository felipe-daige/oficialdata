<?php

namespace App\Console\Commands;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use Illuminate\Console\Command;

/** Sonda dos quatro eixos reais da integração; sem cobrança ou persistência de cliente. */
class TjbaProcessosCommand extends Command
{
    protected $signature = 'tjba:processos {--sistema=eproc : eproc, saj, pje ou projudi} {--grau=1}
        {--processo=} {--cpf=} {--cnpj=} {--nome=} {--oab=} {--somente-relacao} {--json}';

    protected $description = 'Consulta TJBA: eproc/SAJ; PJe por número; Projudi ativo por número, CPF/CNPJ, OAB ou nome. Sistemas atuais usam captcha pago na pesquisa.';

    public function handle(FonteRegistry $registry, ProviderResolver $resolver): int
    {
        $sistema = (string) $this->option('sistema');
        $grau = (string) $this->option('grau');
        if (! in_array($sistema, ['eproc', 'saj', 'pje', 'projudi'], true) || ! in_array($grau, ['1', '2'], true) || (in_array($sistema, ['eproc', 'projudi'], true) && $grau === '2')) {
            $this->error('Escolha eproc/Projudi de 1º grau ou SAJ/PJe de 1º/2º grau.');

            return self::FAILURE;
        }
        $entrada = array_filter(['processo' => $this->option('processo'), 'cpf' => $this->option('cpf'),
            'cnpj' => $this->option('cnpj'), 'nome' => $this->option('nome'), 'oab' => $this->option('oab')],
            fn ($v) => is_string($v) && trim($v) !== '');
        if (count($entrada) !== 1) {
            $this->error('Informe exatamente um eixo de busca.');

            return self::FAILURE;
        }
        $chave = 'tjba_'.$sistema.'_'.($grau === '1' ? 'primeiro' : 'segundo').'_grau';
        $fonte = $registry->get($chave);
        if ($fonte === null || ! $fonte->pronta()) {
            $this->error('A integração está desabilitada. Confira os gates TJBA.');

            return self::FAILURE;
        }
        $params = $fonte->params($entrada) + ['somente_relacao' => (bool) $this->option('somente-relacao')];
        $r = $resolver->resolver($fonte->provider())->consultar($fonte->slugPara($entrada), $params);
        $saida = ['fonte' => $chave, 'status' => $r->status, 'mensagem' => $r->mensagem,
            'processos' => count($r->raw['data'][0]['processos'] ?? []), 'custo_estimado_reais' => $r->price];
        if ($this->option('json')) {
            $saida['raw'] = $r->raw;
            $saida['normalizado'] = $fonte->normalizar($r->raw, $r->status);
        }
        $this->line(json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return in_array($r->status, ['sucesso', 'nao_encontrado'], true) ? self::SUCCESS : self::FAILURE;
    }
}
