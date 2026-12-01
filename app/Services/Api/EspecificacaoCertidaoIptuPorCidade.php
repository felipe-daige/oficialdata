<?php

namespace App\Services\Api;

use App\Support\Consultas\MarcaCnd;
use Illuminate\Support\Str;

/**
 * Certidão de IPTU de UMA cidade, com a cidade fixada na rota (`certidao-iptu-belo-horizonte`).
 *
 * Gerada pelo catálogo a partir de cada linha do mapa `consultas.cnd_imovel_municipal.municipios`
 * ({@see CatalogoApisProprias}): cidade nova no mapa ganha endpoint sem classe nova. Mesmo desenho
 * dos endpoints por UF da CND estadual: quem decide a cidade é a rota ({@see alvoFixo()}), e um
 * `imovel_prefeitura` no corpo não desvia a emissão para outra prefeitura.
 *
 * 🔴 Não é a canônica da chave: a geral `certidao-iptu` representa a fonte no catálogo.
 */
class EspecificacaoCertidaoIptuPorCidade extends EspecificacaoCertidaoIptu
{
    private ?string $chaveCidade = null;

    public function comCidade(string $chave): static
    {
        $copia = clone $this;
        $copia->chaveCidade = $chave;

        return $copia;
    }

    public function slug(): string
    {
        return 'certidao-iptu-'.Str::slug($this->cidade()['nome'] ?? $this->chave());
    }

    public function nome(): string
    {
        $cidade = $this->cidade();

        return 'Certidão de IPTU: '.($cidade['nome'] ?? $this->chave()).'/'.strtoupper((string) ($cidade['uf'] ?? ''));
    }

    public function resumo(): string
    {
        return 'Certidão de débitos de IPTU de um imóvel de '.($this->cidade()['nome'] ?? $this->chave())
            .', emitida pela prefeitura a partir da inscrição imobiliária, com o PDF oficial.';
    }

    public function integravel(): bool
    {
        return self::cidadeProvada($this->chave());
    }

    public function alvoFixo(): array
    {
        return ['imovel_prefeitura' => $this->chave()];
    }

    public function canonicaDaFonte(): bool
    {
        return false;
    }

    protected function jurisdicao(): array
    {
        return [strtoupper((string) ($this->cidade()['uf'] ?? 'BR'))];
    }

    protected function nomeOrgao(): string
    {
        return 'Prefeitura de '.($this->cidade()['nome'] ?? $this->chave());
    }

    public function orgao(): array
    {
        $orgao = parent::orgao();
        $cidade = $this->cidade();
        $marca = MarcaCnd::para('cnd_municipal', ['municipio' => $cidade['nome'] ?? '', 'uf' => $cidade['uf'] ?? '']);
        $orgao['logo'] = $marca['logo'] ?? $orgao['logo'];

        return $orgao;
    }

    public function parametros(): array
    {
        return array_values(array_filter(
            parent::parametros(),
            fn (array $p) => ($p['nome'] ?? '') !== 'imovel_prefeitura',
        ));
    }

    public function exemploRequisicao(): array
    {
        $exemplo = parent::exemploRequisicao();
        unset($exemplo['imovel_prefeitura']);

        return $exemplo;
    }

    protected function parametroInscricao(): array
    {
        $parametro = parent::parametroInscricao();

        $rotulo = \App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::rotuloIdentificador($this->cidade());

        $parametro['descricao'] = $rotulo !== null
            ? 'Nesta cidade é o '.$rotulo.', no carnê do IPTU, só com dígitos. Número em outro formato é recusado sem cobrar.'
            : 'Inscrição imobiliária como está no carnê do IPTU (com ou sem pontos). Em Belo Horizonte é o índice cadastral; em São Paulo, o SQL.';

        return $parametro;
    }

    private function chave(): string
    {
        return (string) $this->chaveCidade;
    }

    /** @return array<string, mixed> */
    private function cidade(): array
    {
        return (array) (config('consultas.cnd_imovel_municipal.municipios')[$this->chave()] ?? []);
    }
}
