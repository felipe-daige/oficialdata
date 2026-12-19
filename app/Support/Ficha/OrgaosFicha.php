<?php

namespace App\Support\Ficha;

use App\Support\LogoMiniatura;
use Illuminate\Support\Arr;

/**
 * Logos dos órgãos que emitem cada documento e que cada ficha consulta (Felipe, 14/12/2026: "utilizar as
 * logos dos órgãos oficiais tanto na tela do admin quanto pro usuário quando ele for selecionar").
 *
 * As marcas são as da OficialData (`config/orgaos.php`, arquivos locais em `public/images/orgaos/`,
 * servidos também no domínio da Ficha). Nos cartões, as marcas vêm das fontes do imóvel e de
 * `ConsultasPessoaFicha`, via `orgaos.por_fonte` e os símbolos de processos por UF, e saem na ordem
 * única de `ORDEM`, com o ONR primeiro.
 * Fontes sem marca configurada ficam de fora. Documentos avulsos com emissor variável (cível do TJ,
 * IPTU) mostram exemplos. A fonte do admin usa `orgaos.por_fonte`.
 */
final class OrgaosFicha
{
    /** Documento avulso (slug de `DocumentosFicha`) → marcas de quem emite. */
    public const DOCUMENTOS = [
        'matricula' => ['onr'],
        'inteiro-teor' => ['onr'],
        'pesquisa-nacional' => ['onr'],
        'pesquisa-previa' => ['onr'],
        'certidao-onus' => ['onr'],
        'certidao-propriedade' => ['onr'],
        'protocolo-eletronico' => ['onr'],
        'monitor-registral' => ['onr'],
        'quem-foi-dono' => ['onr'],
        'pesquisa-qualificada' => ['onr'],
        'outras-certidoes' => ['onr'],
        'certidao-iptu' => ['prefeitura_sp'],
        'certidao-trabalhista' => ['tst'],
        'certidao-civel-tj' => ['tjsp', 'tjmg', 'tjrj'],
        'certidao-justica-federal' => ['cjf'],
        'protestos' => ['cenprot'],
        'debitos-federais' => ['receita_federal', 'pgfn'],
        'empresas-socio' => ['receita_federal'],
        'dividas' => ['pgfn'],
        'sancoes' => ['cgu', 'cnj', 'ofac', 'onu'],
        'processos' => ['cnj'],
    ];

    /**
     * Sem órgão emissor (15/12/2026): o cliente envia o PDF e a Ficha lê. A marca do ONR ali dizia que o cartório emitia;
     * a tela mostra o ícone do documento.
     */
    public const SEM_ORGAO = ['leitura-matricula', 'endereco-recente', 'contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome'];

    /** Quem fala com o cliente pelo documento (a linha embaixo do nome). */
    public const EMISSORES = [
        'certidao-iptu' => 'Prefeitura da cidade',
        'leitura-matricula' => 'Você envia o PDF. A Ficha lê.',
        'certidao-trabalhista' => 'Tribunal Superior do Trabalho',
        'certidao-civel-tj' => 'Tribunal de Justiça do estado',
        'certidao-justica-federal' => 'Justiça Federal',
        'protestos' => 'Cartórios de protesto (Cenprot)',
        'debitos-federais' => 'Receita Federal e PGFN',
        'empresas-socio' => 'Receita Federal',
        'dividas' => 'PGFN e Cadin Nacional',
        'sancoes' => 'Cadastros nacionais e listas internacionais',
        'processos' => 'Tribunais de todo o Brasil',
        // Bureau privado, sem marca nossa para mostrar: só o nome.
        'endereco-recente' => 'Quod, bureau de crédito',
        'contatos-enderecos' => 'Base privada de localização',
        'endereco-completo' => 'Quod e base privada de localização',
        'cpf-pelo-nome' => 'Base privada de localização',
    ];

    /** Fontes do imóvel principal de cada ficha. */
    private const IMOVEL = [
        'posso-comprar' => ['registradores_matricula', 'cnd_imovel_municipal'],
        'pronto-para-anunciar' => ['registradores_matricula', 'cnd_imovel_municipal'],
        'kit-da-escritura' => ['registradores_matricula'],
        'vigia-ate-a-escritura' => ['registradores_matricula'],
    ];

    /**
     * Ordem única da faixa "Consulta direto em" (Felipe, 15/12/2026): a mesma em todas as fichas, com o
     * cartório primeiro. Marca fora desta lista vem depois, na ordem das fontes. A faixa só aparece nos
     * cartões de "Antes do negócio"; se a ficha de bens ganhar a sua, `spu` e `incra` entram logo depois
     * do `onr` (os três são cadastros de imóvel, o assunto dela; decisão de 15/12/2026).
     */
    public const ORDEM = ['onr', 'cnj', 'cjf', 'cenprot', 'pgfn', 'tst', 'receita_federal', 'cgu', 'ofac', 'onu'];

    /** Símbolos de processos por UF em `ConsultasPessoaFicha` e suas marcas nacionais. */
    private const SIMBOLOS = ['tj_processos' => 'cnj', 'trf_processos' => 'cjf'];

    /** @return list<array{nome: string, src: string}> */
    public static function doDocumento(string $slug): array
    {
        return self::logos(self::DOCUMENTOS[$slug] ?? []);
    }

    /** @return list<array{nome: string, src: string}> */
    public static function daFicha(string $slug): array
    {
        return self::logos(self::marcasDaFicha($slug));
    }

    /** @return list<string> */
    public static function marcasDaFicha(string $slug): array
    {
        $fontes = self::IMOVEL[$slug] ?? [];
        foreach (ConsultasPessoaFicha::de($slug) as $pessoa) {
            foreach ($pessoa['itens'] as $item) {
                array_push($fontes, ...Arr::flatten($item['fontes']));
            }
        }

        $marcas = [];
        foreach ($fontes as $fonte) {
            $marca = self::SIMBOLOS[$fonte] ?? config('orgaos.por_fonte.'.$fonte);
            if (is_string($marca)) {
                $marcas[] = $marca;
            }
        }

        $marcas = array_values(array_unique($marcas));
        $posicao = fn (string $marca): int => ($i = array_search($marca, self::ORDEM, true)) === false ? count(self::ORDEM) : $i;
        // `usort` é estável: as marcas fora da ordem única mantêm a ordem das fontes.
        usort($marcas, fn (string $a, string $b): int => $posicao($a) <=> $posicao($b));

        return $marcas;
    }

    /** Nome curto de quem emite o documento, para a linha embaixo do nome. */
    public static function emissor(string $slug): ?string
    {
        if (isset(self::EMISSORES[$slug])) {
            return self::EMISSORES[$slug];
        }

        return match (self::DOCUMENTOS[$slug][0] ?? null) {
            null => null,
            'onr' => 'Cartório de imóveis (ONR)',
            default => self::sigla((string) config('orgaos.marcas.'.self::DOCUMENTOS[$slug][0].'.nome')),
        };
    }

    /** A marca da fonte do admin (`orgaos.por_fonte`); sem marca, as iniciais do nome. */
    public static function daFonte(string $chave, string $nome): array
    {
        $marca = config('orgaos.por_fonte.'.$chave);
        $logo = is_string($marca) ? self::logos([$marca]) : [];

        return $logo[0] ?? ['nome' => $nome, 'src' => null, 'iniciais' => self::iniciais($nome)];
    }

    /** @return list<array{nome: string, src: string}> */
    public static function logos(array $marcas): array
    {
        $logos = [];
        foreach ($marcas as $marca) {
            $dados = config('orgaos.marcas.'.$marca);
            if (! is_array($dados) || ! is_string($dados['logo'] ?? null) || ! is_file(public_path($dados['logo']))) {
                continue;
            }
            $logos[] = ['nome' => (string) ($dados['nome'] ?? $marca), 'src' => '/'.LogoMiniatura::caminho($dados['logo'])];
        }

        return $logos;
    }

    /** "Central Nacional de Protesto (CENPROT)" vira "CENPROT"; sem sigla, o nome todo. */
    public static function sigla(string $nome): string
    {
        return preg_match('/\(([^)]+)\)\s*$/u', $nome, $m) ? $m[1] : $nome;
    }

    public static function iniciais(string $nome): string
    {
        $palavras = preg_split('/[^\p{L}\p{N}]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return mb_strtoupper(mb_substr($palavras[0], 0, 1).mb_substr($palavras[1] ?? '', 0, 1));
    }
}
