<?php

namespace App\Support\Monitoramento;

/**
 * Etiqueta curta do TIPO da movimentação, para a lista do acervo ("Intimação", "Aguardando
 * decisão", "Arquivado").
 *
 * É a única cor da linha: o advogado bate o olho na coluna e sabe onde há prazo correndo, onde o
 * juiz decidiu e o que está parado. Não substitui o tier do `ClassificadorMovimentacao` (que
 * decide o que notifica); é só leitura de tela, e o desconhecido cai em "Expediente", neutro.
 *
 * A palavra-chave (casada no começo de palavra) que aparece PRIMEIRO no texto vence, e no empate
 * a mais longa: o tipo do ato vem no começo ("Conclusos para decisão" é espera, não decisão;
 * "Expedida a intimação eletrônica - Sentença" é intimação). Calibrado em 2026-10-25 com os
 * textos mais frequentes da base.
 *
 * Cada `cor` tem par claro/escuro em `public/css/acervo-tabela.css` (`.acervo-tag--{cor}`).
 */
final class TipoMovimentacao
{
    /** @var array<string, array{cor: string, termos: array<string, string>}> termo => rótulo */
    private const TIPOS = [
        'retomado' => ['cor' => 'verde', 'termos' => [
            'termino da suspensao' => 'Retomado', 'fim da suspensao' => 'Retomado',
            'revogada a suspensao' => 'Retomado', 'desarquiv' => 'Retomado',
            'reativacao' => 'Retomado', 'distribuido' => 'Distribuído', 'distribuicao' => 'Distribuído',
        ]],
        'aguarda' => ['cor' => 'ambar', 'termos' => [
            'conclus' => 'Aguardando decisão',
            'processo suspenso' => 'Suspenso', 'suspensao do processo' => 'Suspenso',
            'suspenso' => 'Suspenso', 'suspensao' => 'Suspenso', 'sobrestad' => 'Suspenso',
            'sobrestamento' => 'Suspenso',
        ]],
        'prazo' => ['cor' => 'laranja', 'termos' => [
            'intima' => 'Intimação', 'comunicacao eletronica' => 'Intimação', 'citacao' => 'Citação',
            'citad' => 'Citação', 'mandado' => 'Mandado', 'publica' => 'Publicação', 'dje' => 'Publicação',
            'diario da justica' => 'Publicação', 'disponibiliza' => 'Publicação',
            'prazo' => 'Prazo', 'suspensao do prazo' => 'Prazo', 'decurso' => 'Prazo',
            'audiencia' => 'Audiência',
        ]],
        'decisao' => ['cor' => 'roxo', 'termos' => [
            'extint' => 'Encerramento', 'extincao' => 'Encerramento',
            'transito em julgado' => 'Encerramento', 'transitado em julgado' => 'Encerramento',
            'sentenca' => 'Sentença', 'julgad' => 'Sentença', 'julgamento' => 'Sentença',
            'acordao' => 'Decisão', 'decisao' => 'Decisão', 'decisoes' => 'Decisão',
            'liminar' => 'Decisão', 'tutela' => 'Decisão', 'deferid' => 'Decisão', 'indeferid' => 'Decisão',
            'concedid' => 'Decisão', 'homolog' => 'Decisão', 'penhora' => 'Penhora', 'bloqueio' => 'Bloqueio',
            'despacho' => 'Despacho',
        ]],
        'instancia' => ['cor' => 'azul', 'termos' => [
            'remetidos os autos para o tribunal' => 'Mudou de instância',
            'remetidos os autos ao tribunal' => 'Mudou de instância',
            'remetidos os autos (em grau de recurso)' => 'Mudou de instância',
            'recebidos os autos do tribunal' => 'Mudou de instância',
            'remessa ao tribunal' => 'Mudou de instância', 'instancia superior' => 'Mudou de instância',
            'superior tribunal' => 'Mudou de instância', 'devolvidos a origem' => 'Mudou de instância',
            'baixa a origem' => 'Mudou de instância', 'agravo' => 'Recurso', 'apelacao' => 'Recurso',
            'recurso' => 'Recurso', 'embargos de declaracao' => 'Recurso',
        ]],
        'arquivado' => ['cor' => 'cinza', 'termos' => [
            'arquiv' => 'Arquivado', 'baixa definitiva' => 'Arquivado',
        ]],
        'expediente' => ['cor' => 'neutro', 'termos' => [
            'juntada' => 'Expediente', 'juntado' => 'Expediente', 'peticao' => 'Expediente',
            'ato ordinatorio' => 'Expediente', 'substabelec' => 'Expediente',
            'remetidos os autos' => 'Expediente', 'recebidos os autos' => 'Expediente',
            'redistribu' => 'Expediente',
        ]],
    ];

    /** @return array{tipo: string, rotulo: string, cor: string} */
    public static function de(?string $texto): array
    {
        $normalizado = self::normalizar((string) $texto);
        $melhor = null;

        foreach (self::TIPOS as $tipo => $def) {
            foreach ($def['termos'] as $termo => $rotulo) {
                // Começo de palavra: "citad" não pode casar dentro de "solicitado".
                if (preg_match('/(?<![a-z])'.preg_quote($termo, '/').'/u', $normalizado, $m, PREG_OFFSET_CAPTURE) !== 1) {
                    continue;
                }
                $chave = [$m[0][1], -strlen($termo)];
                if ($melhor === null || $chave < $melhor['chave']) {
                    $melhor = ['chave' => $chave, 'tipo' => $tipo, 'rotulo' => $rotulo, 'cor' => $def['cor']];
                }
            }
        }

        if ($melhor === null) {
            return ['tipo' => 'expediente', 'rotulo' => 'Expediente', 'cor' => 'neutro'];
        }

        return ['tipo' => $melhor['tipo'], 'rotulo' => $melhor['rotulo'], 'cor' => $melhor['cor']];
    }

    private static function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $texto)));

        return strtr($texto, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e',
            'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o',
            'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);
    }
}
