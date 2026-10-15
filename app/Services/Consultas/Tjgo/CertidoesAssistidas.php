<?php

namespace App\Services\Consultas\Tjgo;

/** Modelos oficiais conferidos por GET; disponibilidade comercial não implica emissão automática. */
class CertidoesAssistidas
{
    public const MODALIDADES = [
        'certidao_tjgo_civel_1g_pj' => ['nome' => 'Certidão Cível PJ — 1º grau (TJGO)', 'modelo' => 33056, 'pessoas' => ['PJ'], 'area' => 'Cível'],
        'certidao_tjgo_criminal_1g_pj' => ['nome' => 'Certidão Criminal PJ — 1º grau (TJGO)', 'modelo' => 33056, 'pessoas' => ['PJ'], 'area' => 'Criminal'],
        'certidao_tjgo_licitacao' => ['nome' => 'Certidão para Licitação (TJGO)', 'modelo' => 32156, 'pessoas' => ['PJ']],
        'certidao_tjgo_manual_1g_pf' => ['nome' => 'Certidão PF — 1º grau, análise manual (TJGO)', 'modelo' => 32150, 'pessoas' => ['PF'], 'escolhe_area' => true],
        'certidao_tjgo_manual_2g_pf' => ['nome' => 'Certidão PF — 2º grau, análise manual (TJGO)', 'modelo' => 34957, 'pessoas' => ['PF'], 'escolhe_area' => true],
        'certidao_tjgo_manual_2g_pj' => ['nome' => 'Certidão PJ — 2º grau, análise manual (TJGO)', 'modelo' => 34956, 'pessoas' => ['PJ'], 'escolhe_area' => true],
        'certidao_tjgo_autoria_pf' => ['nome' => 'Certidão de Autoria PF (TJGO)', 'modelo' => 32755, 'pessoas' => ['PF']],
        'certidao_tjgo_autoria_pj' => ['nome' => 'Certidão de Autoria PJ (TJGO)', 'modelo' => 32855, 'pessoas' => ['PJ']],
        'certidao_tjgo_execucao' => ['nome' => 'Certidão de Execução (TJGO)', 'modelo' => 32355, 'pessoas' => ['PF', 'PJ'], 'processo' => true],
        'certidao_tjgo_interdicao' => ['nome' => 'Certidão de Interdição (TJGO)', 'modelo' => 30494, 'pessoas' => ['PF']],
        'certidao_tjgo_pratica_forense' => ['nome' => 'Certidão de Prática Forense (TJGO)', 'modelo' => 24317, 'pessoas' => ['PF'], 'pratica' => true],
        'certidao_tjgo_narrativa_digital' => ['nome' => 'Certidão Narrativa — processo digital (TJGO)', 'modelo' => 22547, 'pessoas' => ['PF', 'PJ'], 'processo' => true],
        'certidao_tjgo_narrativa_fisica' => ['nome' => 'Certidão Narrativa — processo físico (TJGO)', 'modelo' => 36057, 'pessoas' => ['PF', 'PJ'], 'processo' => true],
    ];

    public static function de(string $chave): array
    {
        return self::MODALIDADES[$chave] ?? throw new \InvalidArgumentException('Modalidade TJGO desconhecida.');
    }

    public static function portal(string $chave): string
    {
        return 'https://projudi.tjgo.jus.br/GuiaEmissaoPrevia?Id_GuiaModelo='.self::de($chave)['modelo'].'&PaginaAtual=2';
    }

    public static function metadados(): array
    {
        $out = [];
        foreach (self::MODALIDADES as $chave => $m) {
            $out[$chave] = [
                'descricao' => 'Solicite atendimento para esta certidão do TJGO. A equipe confere a competência, as custas e o prazo. Você aprova o total antes da cobrança e da emissão.',
                'uf_escopo' => ['GO'], 'tipos_pessoa' => $m['pessoas'],
                'solicita_orcamento' => true,
                'especificidades' => [['rotulo' => 'Custas sob aprovação', 'peso' => 4, 'texto' => 'Solicitar orçamento não cobra saldo. Custas e serviço são discriminados antes da aprovação. A entrega depende da análise do tribunal; não há emissão automática nem resultado presumido.']],
            ];
        }

        return $out;
    }
}
