<?php

namespace App\Support\Landing;

use App\Support\Api\PortalApi;
use App\Support\Marca;

final class NavegacaoPublica
{
    /** Também vale em erros de rota, antes de existir uma rota nomeada. */
    public static function emConsultaCnpj(): bool
    {
        return request()->is('consulta', 'consulta/*', 'consulta-cnpj', 'consulta-cnpj/*');
    }

    /** Mesmos destinos e estado atual nos menus, nos atalhos e no rodapé. */
    public static function site(): array
    {
        $home = route('home');
        $plataforma = [
            self::link('Ficha de exemplo', $home.'#topo', 'pessoas', 'Veja como os dados se conectam'),
            self::link('Consultas por assunto', $home.'#descobre', 'catalogo', 'Explore as fontes disponíveis'),
            self::link('Produtos processuais', $home.'#processos', 'juridico', 'Busque e acompanhe processos'),
            self::link('Imóveis e cartório', route('solucoes.ferramenta', ['ferramenta' => 'imoveis']), 'imoveis', 'Pesquise bens e matrículas', request()->is('solucoes/imoveis')),
        ];
        $publicos = [];
        foreach (PaginasPublico::all() as $slug => $pagina) {
            $publicos[] = self::link(
                $pagina['nav'],
                route('publico', ['publico' => $slug]),
                $pagina['nav_icone'],
                $pagina['nav_descricao'],
                request()->is($slug)
            );
        }

        $consultaCnpj = self::emConsultaCnpj();
        $consulta = self::link('Consulta CNPJ grátis', route('consulta'), ativo: $consultaCnpj);
        $comoFunciona = self::link('Como funciona', $home.'#como-funciona');
        $duvidas = self::link('Perguntas frequentes', $home.'#duvidas');
        // Na ficha, o visitante procura a empresa consultada. A agenda pertence à plataforma.
        $contato = $consultaCnpj ? [] : [self::link('Falar com especialista', route('agendar'), ativo: request()->is('agendar'))];
        $precos = self::link('Preços', route('precos'), ativo: request()->is('precos'));
        $api = self::link('API', route('apis'), ativo: request()->is('apis', 'apis/*'));
        $sobre = self::link('Sobre a OficialData', route('sobre'), ativo: request()->is('sobre'));

        return [
            'inicio' => '/',
            'consultaCnpj' => $consultaCnpj,
            'entrar' => route('login', [], false),
            'cadastro' => route('signup', [], false),
            'grupos' => [
                'plataforma-menu' => self::grupo('Plataforma', $plataforma, [$comoFunciona, $consulta]),
                'solutions-menu' => self::grupo('Para quem', $publicos, [$duvidas, ...$contato]),
            ],
            'links' => [$precos, $api],
            'rodape' => [
                'Plataforma' => [...$plataforma, $consulta],
                'Para quem' => $publicos,
                'OficialData' => [$sobre, $precos, $api, $duvidas, ...$contato],
            ],
        ];
    }

    public static function api(): array
    {
        return [
            'inicio' => Marca::urlApi('/docs'),
            'entrar' => PortalApi::url('/entrar'),
            'cadastro' => Marca::url('/cadastro'),
            'grupos' => [],
            'links' => [
                self::link('Documentação', Marca::urlApi('/docs'), ativo: request()->is('docs', 'docs/*')),
                self::link('Guia', Marca::urlApi('/guia'), ativo: request()->is('guia')),
                self::link('Preços', Marca::urlApi('/precos-por-volume'), ativo: request()->is('precos-por-volume')),
                self::link('OpenAPI', Marca::urlApi('/openapi.json')),
            ],
        ];
    }

    private static function grupo(string $titulo, array $itens, array $atalhos): array
    {
        $ativo = in_array(true, array_column([...$itens, ...$atalhos], 'ativo'), true);

        return compact('titulo', 'itens', 'atalhos', 'ativo');
    }

    private static function link(string $rotulo, string $url, string $icone = '', string $descricao = '', bool $ativo = false): array
    {
        return compact('rotulo', 'url', 'icone', 'descricao', 'ativo');
    }
}
