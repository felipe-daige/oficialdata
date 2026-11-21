<?php

namespace App\Support\Whatsapp;

/**
 * Imagem fixa de cada tipo de aviso ao cliente no WhatsApp (18/11/2026): a conversa virava parede
 * de texto, e a imagem do tipo deixa reconhecer de relance o que chegou.
 *
 * Os arquivos moram no host em `public/binary_files/whatsapp/<tipo>.jpg`, pasta montada em app,
 * worker e scheduler (`public/images` só existe no app, e quem envia é o worker): trocar a arte é
 * trocar o arquivo, sem deploy. São QUADRADOS (1080×1080) de propósito — o WhatsApp do iPhone
 * recorta a miniatura num quadrado central, e a faixa larga perdia o título.
 *
 * Arquivo ausente ou vazio devolve `null` e o aviso sai só em texto: imagem é enfeite, nunca motivo
 * para o aviso não sair.
 */
final class ImagemAviso
{
    public const MOVIMENTACAO = 'movimentacao';

    public const RESUMO_PROCESSOS = 'resumo-processos';

    public const MONITORAMENTO_CERTIDOES = 'monitoramento-certidoes';

    public const CERTIDAO_PRONTA = 'certidao-pronta';

    public const CERTIDOES_PRONTAS = 'certidoes-prontas';

    private const TIPOS = [
        self::MOVIMENTACAO, self::RESUMO_PROCESSOS, self::MONITORAMENTO_CERTIDOES,
        self::CERTIDAO_PRONTA, self::CERTIDOES_PRONTAS,
    ];

    public static function nomeArquivo(string $tipo): string
    {
        return $tipo.'.jpg';
    }

    public static function caminho(string $tipo): string
    {
        return public_path('binary_files/whatsapp/'.self::nomeArquivo($tipo));
    }

    /** Bytes da imagem do tipo; `null` para tipo desconhecido, arquivo ausente ou vazio. */
    public static function bytes(?string $tipo): ?string
    {
        if ($tipo === null || ! in_array($tipo, self::TIPOS, true)) {
            return null;
        }

        $caminho = self::caminho($tipo);
        if (! is_file($caminho)) {
            return null;
        }

        $bytes = @file_get_contents($caminho);

        return $bytes === false || $bytes === '' ? null : $bytes;
    }
}
