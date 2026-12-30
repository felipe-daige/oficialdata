<?php

namespace App\Support\Pdf;

use App\Support\Consultas\MetadadosFonte;
use App\Support\LogoPdf;
use App\Support\LogoTribunal;
use App\Support\NomeFonte;
use App\Support\RegistroImoveisApresentacao;
use Illuminate\Support\Str;

/** A instituição que responde pela informação e o fornecedor que a transporta são coisas distintas. */
final class OrigemComprovante
{
    public const AVISO = 'Fonte comercial, sem fé pública. Serve para localizar, não para provar.';

    private const PRIVADAS = [
        'investigativa_cpf', 'titular_telefone', 'titular_email', 'busca_cpf_por_nome',
        'credito_score_pf', 'credito_score_pj', 'serasa', 'cadastro_quod', 'renda_presumida', 'quod_restritivo_acoes',
        'vinculos_societarios', 'obito_parentescos', 'enderecos', 'cadastro_quod_pf', 'cadastro_quod_pj',
    ];

    /** Escondem o campo ou o rótulo. No valor podem ser parte de um nome real, como "Fornecedora Modelo Ltda". */
    private const CAMPOS_DO_FORNECEDOR = ['provedor', 'provider', 'fornecedor', 'logo', 'foto', 'imagem'];

    private const MARCAS_DO_FORNECEDOR = ['skynet', 'infosimples', 'direct data', 'directdata', 'sollos', 'quod', 'appconsultaai', 'buskar'];

    public static function comercial(string $chave, array $dados = []): bool
    {
        $tipo = $dados['tipo_fonte'] ?? '';

        return ResultadoFonte::veicular($chave) || isset($dados['veiculos']) || isset($dados['placa'])
            || in_array($chave, self::PRIVADAS, true) || ! empty($dados['comercial'])
            || (is_string($tipo) && strcasecmp($tipo, 'comercial') === 0);
    }

    public static function identificar(string $chave, bool $comercial): array
    {
        if ($comercial) {
            $nome = match ($chave) {
                'cadastro_quod', 'cadastro_quod_pf', 'cadastro_quod_pj' => 'Cadastro de Pessoa',
                'veicular_buskar_total' => 'Dados do Veículo',
                default => in_array($chave, self::PRIVADAS, true) || (ResultadoFonte::veicular($chave) && config("consultas.fonte_nome.{$chave}"))
                    ? NomeFonte::de($chave) : (ResultadoFonte::veicular($chave) ? 'Dados do Veículo' : 'Consulta Comercial'),
            };

            return ['nome' => $nome, 'orgao' => 'Base Comercial', 'selo' => 'Comercial', 'logo' => null, 'site' => null];
        }

        $codigo = config("orgaos.por_fonte.{$chave}");
        $marca = is_string($codigo) ? config("orgaos.marcas.{$codigo}", []) : [];
        $logo = $marca['logo'] ?? LogoTribunal::para(null, $chave)['logo'] ?? null;

        return [
            'nome' => match ($chave) {
                'pgfn_devedores' => 'Lista de Devedores da PGFN',
                'cnd_federal', 'cnd_federal_direta' => 'Certidão de Débitos Federais',
                'cadastro' => 'Cadastro Nacional da Pessoa Jurídica',
                'pesquisa_previa_bens' => 'Pesquisa Prévia de Imóveis',
                default => NomeFonte::de($chave),
            },
            'orgao' => match ($chave) {
                'cnd_federal', 'cnd_federal_direta' => 'Receita Federal e PGFN',
                'pesquisa_previa_bens' => 'Registro de Imóveis do Brasil (ONR)',
                default => $marca['nome'] ?? MetadadosFonte::origem($chave),
            },
            'selo' => 'Oficial',
            'logo' => self::logo($logo),
            'site' => $marca['site'] ?? null,
        ];
    }

    /**
     * Nenhum recurso vindo da resposta remota pode virar imagem de marca. A miniatura JPEG de 128 px vem
     * antes: um PNG transparente custa ao dompdf um laço por pixel (o do TJPR tem 4583 × 2550).
     */
    private static function logo(?string $logo): ?string
    {
        if (! $logo || ! is_file($arquivo = public_path($logo))) {
            return null;
        }
        if ($miniatura = LogoPdf::doArquivo($logo)) {
            return $miniatura;
        }
        $mime = match (strtolower(pathinfo($arquivo, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => null,
        };

        return $mime ? 'data:'.$mime.';base64,'.base64_encode(file_get_contents($arquivo)) : null;
    }

    public static function paraExibicao(string $chave, array $dados, bool $comercial): array
    {
        $cartorio = RegistroImoveisApresentacao::fonte($chave) || str_contains($chave, 'protesto') || str_contains($chave, 'cartorio')
            || isset($dados['cartorio']) || isset($dados['registros'][0]['cartorio']);
        if (! $comercial && ! $cartorio) {
            return $dados;
        }

        // Omitir também notas, títulos ou valores que repitam uma identidade protegida.
        $ocultar = [];
        if ($cartorio) {
            $ocultar = ['solicitante', 'requerente', 'solicitado por', 'requerido por', 'nome_solicitante'];
        }
        if ($comercial) {
            unset($dados['mensagem'], $dados['localizacoes'], $dados['capturas'], $dados['procedencia'], $dados['origem_paginas']);
        }
        // Algumas fontes também repetem o nome do fornecedor ou do requerente em outro campo.
        $campos = $comercial ? ['provedor', 'provider', 'fornecedor', 'nome_provedor', 'nome_fornecedor'] : [];
        if ($cartorio) {
            array_push($campos, 'solicitante', 'requerente', 'nome_requerente', 'nome_solicitante');
        }
        foreach ($campos as $campo) {
            $nome = $dados[$campo] ?? null;
            if (is_array($nome)) {
                $nome = $nome['nome'] ?? null;
            }
            if (is_string($nome) && filled($nome)) {
                $ocultar[] = mb_strtolower(trim($nome));
            }
        }

        return self::filtrar($dados, $ocultar, $comercial);
    }

    private static function filtrar(array $dados, array $ocultar, bool $comercial): array
    {
        $marcas = '/(?<![\pL\pN])('.implode('|', self::MARCAS_DO_FORNECEDOR).')(?![\pL\pN])/iu';
        $rotulado = '/^\s*('.implode('|', self::CAMPOS_DO_FORNECEDOR).')\s*:/iu';
        $valorOculto = static fn ($v) => is_string($v) && (Str::contains(mb_strtolower($v), $ocultar)
            || ($comercial && (preg_match($marcas, $v) || preg_match($rotulado, $v))));
        $campoOculto = static fn ($v) => is_string($v) && Str::contains(mb_strtolower($v),
            $comercial ? [...$ocultar, ...self::CAMPOS_DO_FORNECEDOR, ...self::MARCAS_DO_FORNECEDOR] : $ocultar);
        foreach ($dados as $campo => $valor) {
            // `titulo` só é rótulo na ficha e na lista. Num registro ele é dado.
            $titulo = is_array($valor) && (isset($valor['itens']) || isset($valor['listas']) || isset($valor['linhas'])) ? $valor['titulo'] ?? null : null;
            if ($campoOculto($campo) || $valorOculto($valor) || $campoOculto($titulo)
                || (is_array($valor) && ($campoOculto($valor['rotulo'] ?? null) || $valorOculto($valor['titulo'] ?? null)))) {
                unset($dados[$campo]);
            } elseif (is_array($valor)) {
                $dados[$campo] = self::filtrar($valor, $ocultar, $comercial);
            }
        }

        return $dados;
    }
}
