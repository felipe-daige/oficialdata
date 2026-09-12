<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJAL · CRIMINAL (modelo 39), pelo SAJ lido por nós.
 *
 * O nome acima é o que o `<select name="entity.cdModelo">` de `www2.tjal.jus.br/sco` publica —
 * lido do formulário em 2026-09-12, não traduzido do TJSP: os códigos do TJAL (38, 39, 40, 41
 * Execução Fiscal e 52 Militar) não têm relação com os do TJSP (58, 54, 52, 6, 94).
 *
 * `natureza()` continua `null`: nenhum PDF do TJAL foi aberto ainda, e inventar a frase faria
 * TODA certidão do tribunal voltar INDETERMINADO. Entra com a primeira certidão real na mão.
 */
class TjalCriminalFonte extends TjalDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjal_criminal';
    }

    /** Lida do PDF real (certidão 4944164, 2026-09-12): "a pesquisa acima refere-se a …". */
    protected function natureza(): ?string
    {
        return '/^A[ÇC][ÕO]ES CRIMINAIS/u';
    }

    /**
     * A forma COMPLETA do TJAL. Medida em 2026-09-12 pela recusa de validação (sem protocolar) do
     * envio com a forma mínima: *"O campo Nome da mãe deve ser preenchido. O campo Data de
     * nascimento deve ser preenchido."*
     *
     * 🔴 São só deste modelo. A cível (38) e a falência (40) protocolaram SEM os dois, e mandar
     * `dtNascimento` a um modelo que não o declara é o que derruba todo alvo nascido antes de 1968
     * no TJSP — o mesmo motor, o mesmo risco.
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return parent::camposPfDoModelo() + ['nome_mae' => true, 'birthdate' => true];
    }

    protected function modelo(): string
    {
        return '39';
    }
}
