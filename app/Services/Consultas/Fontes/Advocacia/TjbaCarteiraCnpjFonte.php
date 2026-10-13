<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\Contracts\FonteSemMovimentacoes;
use App\Support\Documento;

/** Lista documental adicional; certidão não comprova ausência no tribunal. */
class TjbaCarteiraCnpjFonte extends EsajProcessosFonteBase implements FonteReconheceNumero, FonteSemMovimentacoes
{
    public function chave(): string
    {
        return 'tjba_carteira_cnpj';
    }

    public function provider(): string
    {
        return 'tjba_certidoes';
    }

    public function slug(): string
    {
        return 'tjba-certidoes/carteira';
    }

    protected function tribunal(): string
    {
        return 'tjba';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da Bahia';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.05'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function sistema(): string
    {
        return 'certidao_civel';
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return false;
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjba_certidoes.carteira_cnpj_habilitada', false)
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true);
    }

    public function params(array $alvo): array
    {
        return ['documento' => Documento::normalizar((string) ($alvo['cnpj'] ?? $alvo['documento'] ?? '')),
            'tipo_pessoa' => 'PJ', 'instancia' => 'primeiro_grau', 'modelo' => '1',
            'tipo_participacao' => '3', 'resolver_cadastro' => true];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return (bool) preg_match('/^\d{14}$/', $this->params($alvo)['documento']);
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['sistema_origem', 'escopo_certidao']);
    }

    protected function descricaoEscopo(): string
    {
        return 'cível de primeiro grau';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);
        if (isset($out[$this->chave()])) {
            $out[$this->chave()]['total_detalhados'] = 0;
            $out[$this->chave()]['mensagem'] = 'Descoberta adicional por CNPJ: '.$this->descricaoEscopo().', polos ativo/passivo. Não inclui todos os acervos, terceiros, sigilosos ou processos com baixa definitiva. Distribuições novas podem levar até 48 horas para constar. Não fornece movimentações; certidão vazia não comprova ausência no TJBA.';
        }

        return $out;
    }
}
