<?php

namespace App\Models;

use App\Services\Rfb\NomeCanonico;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Este sócio que a Receita publica mascarado é este CPF" — declaração do usuário.
 *
 * A RFB publica `***400228**` no lugar do CPF do sócio PF. Quando o usuário reconhece a pessoa, a
 * resposta dele é conhecimento sobre alguém, não arranjo de um quadro — por isso vive aqui, e não
 * em `investigacoes.grafo`. Guardada no jsonb da investigação, a declaração morria junto com ela:
 * excluir o quadro e reabrir o mesmo documento obrigava a identificar a mesma pessoa de novo, e um
 * segundo quadro (outra raiz, mesma sócia) nunca aproveitava a resposta.
 *
 * 🔴 **A declaração não é fato de origem, e nunca é aplicada às cegas.** O `GrafoService` só a
 * aceita enquanto a máscara publicada continuar batendo com o CPF declarado
 * (`aplicarIdentificacoes()`): origem que trocou de sócio faz a linha virar inerte em vez de virar
 * verdade velha desenhada como atual.
 *
 * 🔴 **Não promove ninguém a cadastro.** Guardar alguém na base continua sendo clique explícito,
 * pelo `ConsultaController::resolverAlvo` (§8 de docs/produtos/investigacao/README.md).
 *
 * A chave é `(máscara, nome canônico)` — tudo o que a origem publica, e a mesma chave do id do nó
 * mascarado no canvas.
 *
 * Spec: docs/produtos/investigacao/README.md §9
 */
class IdentidadeDeclarada extends Model
{
    protected $table = 'identidades_declaradas';

    /** O usuário disse que é esta pessoa. Só uma por `(user, máscara, nome)`. */
    public const CONFIRMADA = 'confirmada';

    /** O usuário disse que NÃO é. Sem isto, a mesma sugestão voltaria em cada abertura de quadro. */
    public const RECUSADA = 'recusada';

    /**
     * Sentinela no lugar da máscara para a declaração de PESSOA CITADA sem documento.
     *
     * 🔴 Aqui não existe máscara. A do sócio é evidência da origem — a Receita publicou seis
     * dígitos, e é contra eles que `aplicarIdentificacoes()` reconfere a cada abertura. Numa
     * citação não há dígito nenhum, e gravar `mascara(CPF escolhido)` fazia a conferência virar
     * tautologia (a máscara saía do próprio CPF, então batia sempre) e — pior — misturava os dois
     * fluxos: a declaração de um sócio mascarado passava a fundir qualquer citação homônima, e
     * vice-versa, sem ninguém perguntar. O sentinela mantém as duas populações separadas por
     * construção: `declaracoes()` busca por máscaras reais e nunca alcança estas linhas.
     */
    public const CITADA = 'citada';

    protected $fillable = [
        'user_id',
        'mascara',
        'nome_canonico',
        'documento',
        'decisao',
        'investigacao_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function investigacao(): BelongsTo
    {
        return $this->belongsTo(Investigacao::class);
    }

    public function scopeDoUsuario($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * A chave de casamento: máscara + nome canônico, como a origem publica.
     *
     * É a MESMA composição que `GrafoService::idMascarado()` usa para o id do nó — o que permite ao
     * canvas encontrar a declaração sem guardar id de nó em lugar nenhum (id de nó é detalhe de
     * desenho; se ele mudar de forma um dia, a declaração continua válida).
     */
    public static function chave(string $mascara, string $nome): string
    {
        return $mascara.'|'.NomeCanonico::normalizar($nome);
    }
}
