<?php

namespace App\Support\Consultas;

use Illuminate\Support\Str;

/**
 * Requisito de alvo que NÃO é dado da pessoa: é a chave de outra coisa — o veículo (placa), o imóvel
 * (matrícula, SQL do IPTU, CAR, CIB/NIRF, CCIR, parcela SIGEF), a obra (CNO), o arquivamento na junta
 * (NIRE) ou o contato (telefone, e-mail, nome solto). A fonte que exige um destes responde sobre o
 * OBJETO, e só faz sentido recomendá-la quando a pessoa falou dele.
 *
 * Data de nascimento, nome da mãe, UF e ano NÃO entram: são dados do próprio alvo ou da consulta, que
 * se pedem na hora. Na conversa 37 (20/11/2026) "Proprietário do veículo (placa)" foi recomendado para
 * um CPF sem placa nenhuma na conversa — a fonte parte da placa para achar o dono, o contrário do que
 * se queria.
 *
 * Recorte do RECOMENDADOR (catálogo aberto pelo assistente). O roteiro não TIRA a fonte da lista, porque
 * lá a pauta já traz o objeto ("Vendedor de imóvel" é sobre a matrícula); desde 26/11/2026 só deixa a
 * caixa dela desmarcada quando o objeto não foi citado (conversa 29: telefone e e-mail marcados para quem
 * não tinha nenhum dos dois). A tela de Consultas segue mostrando tudo.
 */
final class IdentificadorDeObjeto
{
    /**
     * Campo de `requisitos_alvo` => [rótulo curto, gatilho]. O gatilho casa no texto da pessoa sem acento
     * e em minúsculas: a palavra que nomeia o objeto ou o próprio valor (uma placa, um e-mail).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CAMPOS = [
        'placa' => ['placa', '/\bplacas?\b|veicul|\bcarros?\b|\bmotos?\b|caminh(ao|oes)|\b[a-z]{3}-?\d[a-z0-9]\d{2}\b/'],
        'sql' => ['SQL do IPTU', '/\bsql\b|\biptu\b|contribuinte/'],
        'cno' => ['CNO da obra', '/\bcno\b|\bobras?\b/'],
        'cib' => ['CIB do imóvel rural', '/\bcib\b|\bnirf\b|\bitr\b|rural/'],
        'nirf' => ['NIRF', '/\bcib\b|\bnirf\b|\bitr\b|rural/'],
        'car' => ['CAR', '/\bcar\b|sicar|cadastro ambiental|rural/'],
        'codigo_imovel' => ['código do imóvel no INCRA', '/\bccir\b|\bsncr\b|incra|rural/'],
        'uf_sede' => ['código do imóvel no INCRA', '/\bccir\b|\bsncr\b|incra|rural/'],
        'municipio_sede' => ['código do imóvel no INCRA', '/\bccir\b|\bsncr\b|incra|rural/'],
        'parcela_codigo' => ['parcela do SIGEF', '/sigef|parcela|georreferenc|rural/'],
        'nire' => ['NIRE', '/\bnire\b|junta comercial|jucesp|arquivamento/'],
        'registro' => ['NIRE', '/\bnire\b|junta comercial|jucesp|arquivamento/'],
        'imovel_matricula' => ['matrícula', '/matricula|cartorio|\bimove(l|is)\b/'],
        'imovel_cartorio' => ['matrícula', '/matricula|cartorio|\bimove(l|is)\b/'],
        'imovel_municipio' => ['matrícula', '/matricula|cartorio|\bimove(l|is)\b/'],
        'imovel_uf' => ['matrícula', '/matricula|cartorio|\bimove(l|is)\b/'],
        'telefone' => ['telefone', '/telefone|celular|whats|\(?\b\d{2}\)?\s?9\d{4}-?\d{4}\b/'],
        'email' => ['e-mail', '/e-?mail|@/'],
        'nome_busca' => ['nome sem CPF', '/pelo nome|so (o|tenho o) nome|sem (o )?cpf|nao (sei|tenho) o (cpf|documento)|(descobrir|encontrar|achar|localizar|saber|buscar) o cpf|\*{2,3}[\s.]*\d{3}/'],
    ];

    /**
     * Os identificadores de objeto que a fonte exige e que o texto da pessoa NÃO cita. Vazio = a fonte
     * pode ser recomendada (não exige objeto, ou a pessoa já falou dele).
     *
     * @param  list<string>  $requisitos  `requisitos_alvo` da fonte
     * @return list<string> campos
     */
    public static function faltandoNoTexto(array $requisitos, string $texto): array
    {
        $objeto = array_values(array_filter($requisitos, fn ($c) => isset(self::CAMPOS[$c])));
        if ($objeto === []) {
            return [];
        }
        $normal = Str::lower(Str::ascii($texto));
        foreach ($objeto as $campo) {
            if (preg_match(self::CAMPOS[$campo][1], $normal) === 1) {
                return [];
            }
        }

        return $objeto;
    }

    public static function rotulo(string $campo): string
    {
        return self::CAMPOS[$campo][0] ?? $campo;
    }
}
