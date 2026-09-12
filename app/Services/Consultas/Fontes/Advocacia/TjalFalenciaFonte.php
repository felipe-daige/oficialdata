<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJAL · FALÊNCIA, INSOLVÊNCIA, REC. JUDICIAL/EXTRAJUDICIAL E CONCORDATA (modelo 40), pelo SAJ lido por nós.
 *
 * O nome acima é o que o `<select name="entity.cdModelo">` de `www2.tjal.jus.br/sco` publica —
 * lido do formulário em 2026-09-12, não traduzido do TJSP: os códigos do TJAL (38, 39, 40, 41
 * Execução Fiscal e 52 Militar) não têm relação com os do TJSP (58, 54, 52, 6, 94).
 *
 * `natureza()` continua `null`: nenhum PDF do TJAL foi aberto ainda, e inventar a frase faria
 * TODA certidão do tribunal voltar INDETERMINADO. Entra com a primeira certidão real na mão.
 */
class TjalFalenciaFonte extends TjalDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjal_falencia';
    }

    /** Lida do PDF real (certidão 4944165, 2026-09-12): "a pesquisa acima refere-se a …". */
    protected function natureza(): ?string
    {
        return '/^A[ÇC][ÕO]ES DE FAL[ÊE]NCIA/u';
    }

    protected function modelo(): string
    {
        return '40';
    }
}
