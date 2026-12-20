<?php

namespace App\Console\Commands;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use Illuminate\Console\Command;

/** Sonda dos quatro eixos reais da integração; sem cobrança ou persistência de cliente. */
class TjbaProcessosCommand extends Command
{
    protected $signature = 'tjba:processos {--sistema=eproc : eproc, saj, pje ou projudi} {--grau=1}
        {--processo=} {--cpf=} {--cnpj=} {--nome=} {--oab=} {--somente-relacao} {--json}
        {--uma-pagina : Sonda PJe por documento com uma página e até um captcha}
        {--max-captchas= : Teto de captchas para a sonda PJe por datas}
        {--permitir-paga : Autoriza o custo de captcha da sonda}';

    protected $description = 'Consulta TJBA: eproc/SAJ; PJe por número ou CPF/CNPJ; Projudi ativo por número, CPF/CNPJ, OAB ou nome. Sistemas atuais usam captcha pago na pesquisa.';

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
        // A SAJ é gratuita. Os outros sistemas podem cobrar captcha em qualquer eixo, inclusive CNJ.
        if ($sistema !== 'saj' && ! $this->option('permitir-paga')) {
            $this->error('Esta consulta pode gastar captcha. Autorize com --permitir-paga.');

            return self::FAILURE;
        }
        $umaPagina = (bool) $this->option('uma-pagina');
        $teto = $this->option('max-captchas');
        $sonda = $umaPagina || $teto !== null;
        if ($sonda && ($sistema !== 'pje' || ! (isset($entrada['cnpj']) || isset($entrada['cpf'])))) {
            $this->error('A sonda exige PJe e CPF/CNPJ.');

            return self::FAILURE;
        }
        if ($teto !== null && ($umaPagina || filter_var($teto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)) {
            $this->error('Use --max-captchas com inteiro positivo e sem --uma-pagina.');

            return self::FAILURE;
        }

        $chave = 'tjba_'.$sistema.'_'.($grau === '1' ? 'primeiro' : 'segundo').'_grau';
        $fonte = $registry->get($chave);
        if ($fonte === null || ! $fonte->pronta()) {
            $this->error('A integração está desabilitada. Confira os gates TJBA.');

            return self::FAILURE;
        }
        $params = $fonte->params($entrada) + ['somente_relacao' => $sonda || (bool) $this->option('somente-relacao')];
        if ($umaPagina) {
            $params += ['max_paginas' => 1, 'max_buscas' => 1];
        } elseif ($teto !== null) {
            $params += ['max_buscas' => (int) $teto];
        }
        $r = $resolver->resolver($fonte->provider())->consultar($fonte->slugPara($entrada), $params);
        $saida = ['fonte' => $chave, 'status' => $r->status, 'mensagem' => $r->mensagem,
            'processos' => count($r->raw['data'][0]['processos'] ?? []), 'custo_estimado_reais' => $r->price];
        if ($teto !== null) {
            $data = $r->raw['data'][0] ?? [];
            $saida += [
                'faixas_pesquisadas' => $data['faixas_pesquisadas'] ?? [],
                'periodos_pendentes' => $data['periodos_pendentes'] ?? [],
                'relacao_raiz' => $data['relacao_raiz'] ?? null,
            ];
        }
        if ($this->option('json')) {
            $saida['raw'] = $r->raw;
            $saida['normalizado'] = $fonte->normalizar($r->raw, $r->status);
        }
        $this->line(json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return in_array($r->status, ['sucesso', 'nao_encontrado'], true) ? self::SUCCESS : self::FAILURE;
    }
}
