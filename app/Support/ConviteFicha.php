<?php

namespace App\Support;

use App\Services\Cartorio\LeituraMatriculaService;

/** Convites entre as duas vitrines. Só a origem da indicação pode sair da OficialData. */
final class ConviteFicha
{
    private const DESTINO = 'https://fichadoimovel.com.br';

    public static function habilitado(): bool
    {
        return in_array(config('app.ficha_indicacao'), ['servicos', 'teste'], true);
    }

    /** A origem serve para retomar o formulário. Nunca vira URL de redirecionamento. */
    public static function veioDaFicha(mixed $destino): bool
    {
        if (! is_string($destino) || parse_url($destino, PHP_URL_PATH) !== '/app/ganhe-saldo') {
            return false;
        }

        parse_str((string) parse_url($destino, PHP_URL_QUERY), $origem);

        return ($origem['utm_source'] ?? null) === 'fichadoimovel'
            && ($origem['utm_medium'] ?? null) === 'indicacao'
            && ($origem['utm_campaign'] ?? null) === 'escritorio';
    }

    /** A leitura, quando disponível, controla o convite no próprio card, inclusive após o polling. */
    public static function origemResultado(array $bloco): ?string
    {
        $chave = $bloco['chave'] ?? null;
        if ($chave === 'pesquisa_previa_bens') {
            foreach ($bloco['listas'] ?? [] as $lista) {
                if (! empty($lista['linhas']) && isset($lista['acoes'])) {
                    return 'previa';
                }
            }
        }

        if (in_array($chave, LeituraMatriculaService::FONTES, true)
            && ! empty($bloco['comprovante_url']) && empty($bloco['leitura_matricula'])) {
            return 'matricula';
        }

        return null;
    }

    /** @return array{titulo:string,descricao:string,acao:string,url:string,area:bool}|null */
    public static function para(string $origem): ?array
    {
        if (! self::habilitado()) {
            return null;
        }

        $conteudo = match ($origem) {
            'caso' => ['Vai negociar um imóvel?', 'Confira a matrícula e quem vai assinar na Ficha do Imóvel.', '/', 'Conhecer a Ficha'],
            'imobiliarias' => ['Da captação à escritura', 'Na Ficha do Imóvel, escolha um relatório para comprar, vender ou alugar e reúna os documentos da negociação.', '/', 'Ver relatórios'],
            'imoveis', 'bens', 'previa' => ['Vai seguir com a compra?', 'A Ficha do Imóvel reúne a matrícula e as verificações dos vendedores em um relatório.', '/produtos/posso-comprar', 'Ver relatório de compra'],
            'matricula' => ['Além da matrícula', 'Confira também os vendedores e os documentos para a compra na Ficha do Imóvel.', '/produtos/posso-comprar', 'Ver relatório de compra'],
            'leitura' => ['Vai preparar a escritura?', 'Organize as certidões do imóvel e dos vendedores com o Kit da escritura da Ficha do Imóvel.', '/produtos/kit-da-escritura', 'Ver kit da escritura'],
            default => null,
        };
        if ($conteudo === null) {
            return null;
        }

        [$titulo, $descricao, $pagina, $acao] = $conteudo;
        $area = in_array($origem, ['bens', 'previa', 'matricula', 'leitura'], true);
        $teste = config('app.ficha_indicacao') === 'teste';
        $campanha = $teste ? 'corretor' : 'imobiliaria';
        if ($teste) {
            $descricao = $origem === 'leitura'
                ? 'Confira os vendedores e organize as certidões na Ficha do Imóvel. Experimente o Corretor por 7 dias, sem cartão.'
                : 'Teste o plano Corretor por 7 dias na Ficha do Imóvel. Envie sua matrícula em PDF e ganhe uma leitura grátis, sem cartão.';
            $pagina = '/experimentar';
            $acao = 'Conhecer o teste';
        }

        $query = http_build_query([
            'utm_source' => 'oficialdata',
            'utm_medium' => 'indicacao',
            'utm_campaign' => $campanha,
            'utm_content' => $origem,
        ]);
        $url = self::DESTINO.$pagina.($teste ? '?origem=oficialdata&' : '?').$query;

        return compact('titulo', 'descricao', 'acao', 'url', 'area');
    }
}
