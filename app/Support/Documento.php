<?php

namespace App\Support;

/**
 * Helpers de classificação de documento (CPF × CNPJ) para relatórios e planilhas.
 *
 * Regra de produto (2026-07-08): quando a contraparte é **CPF** (pessoa física), a coluna
 * de regularidade/situação/classificação NÃO deve exibir "não/nunca consultado" — isso
 * sugeriria uma pendência de consulta que não existe. CPF não tem certidão/situação
 * cadastral consultável como PJ, então marcamos explicitamente que é um CPF. Aplicar em
 * TODO export (PDF/XLSX/CSV) que renderize regularidade por contraparte.
 *
 * 🔴 Desde a IN RFB 2.229/2024 o CNPJ tem LETRA, e medir tamanho com `Cnpj::digitos()` deixou
 * de classificar: `00000000E08G14` perde 4 posições no strip e não é nem CPF nem CNPJ. Quem
 * decide o tipo agora é `normalizar()` — ver o docblock dele para o critério de desempate.
 */
final class Documento
{
    /** Rótulo canônico exibido no lugar de "não consultado" quando o documento é um CPF. */
    public const LABEL_CPF = 'CPF (pessoa física)';

    /** Classe de regularidade canônica para CPF (mapeada em ReportTheme::OUTRO nos exports). */
    public const CLASSE_CPF = 'cpf';

    /**
     * A chave canônica do documento, seja ele CPF ou CNPJ: 11 dígitos para CPF, 14 posições
     * `[0-9A-Z]` para CNPJ.
     *
     * É a peça que faltava para migrar os `preg_replace('/\D/')` das colunas MISTAS (as que
     * guardam CPF **ou** CNPJ, como `participantes.documento`): o ramo CPF precisa continuar
     * numérico e o ramo CNPJ não pode mais perder letra, e até aqui não havia como saber qual
     * era qual sem antes normalizar — a circularidade descrita em
     * `docs/plataforma/cnpj-alfanumerico.md`.
     *
     * O desempate, quando há letra no valor, é o **dígito verificador**:
     *
     * - Sem letra nenhuma, devolve os dígitos. Comportamento histórico intacto, DV nenhum
     *   exigido — há CNPJ de DV inválido gravado (dado de teste, importação velha) e ele
     *   continua classificando como CNPJ, como sempre classificou.
     * - Com letra, 14 posições e mod-11 fechando: é CNPJ alfanumérico de verdade.
     * - Com letra e o DV não fechando, a letra era RÓTULO (`"CPF 12345678901"` também mede 14
     *   no alfanumérico) — vale o numérico embutido.
     *
     * O DV é o único sinal confiável aqui: um CNPJ alfanumérico pode ter exatamente 11 dígitos
     * depois do strip (raiz numérica + ordem com 3 letras + DV), e nesse caso medir `digitos()`
     * o classificaria como CPF.
     */
    public static function normalizar(?string $doc): string
    {
        $num = Cnpj::digitos($doc);
        $alfa = Cnpj::normalizar($doc);

        if ($alfa === $num) {
            return $num;
        }

        if (strlen($alfa) === 14 && Cnpj::valido($alfa)) {
            return $alfa;
        }

        if (strlen($num) === 11 || strlen($num) === 14) {
            return $num;
        }

        return strlen($alfa) === 14 ? $alfa : $num;
    }

    public static function ehCpf(?string $doc): bool
    {
        return strlen(self::normalizar($doc)) === 11;
    }

    public static function ehCnpj(?string $doc): bool
    {
        return strlen(self::normalizar($doc)) === 14;
    }

    /**
     * O dígito verificador fecha? Pergunta SEPARADA de `normalizar()`/`ehCnpj()` de propósito.
     *
     * Classificar e validar são coisas diferentes aqui: `normalizar()` tolera DV quebrado porque
     * há CNPJ de dado de teste e de importação velha gravado no banco, e ele sempre classificou
     * como CNPJ. Quem não pode tolerar é **quem vai gastar dinheiro**: origem paga cobra o erro
     * de parâmetro. Na InfoSimples, `606` (param ausente) e `607` (param inválido) são
     * **billable** — o documento errado não devolve nada e ainda assim custa.
     *
     * 🔴 Medido: a vigilância de parte do usuário de demonstração varria o `98765432000110` do
     * `VideoDemoSeeder` (DV que não fecha) em `tribunal/tjsp/segundo-grau`, que valida DV e
     * devolve `607`. R$ 0,20 por varredura, 13 varreduras entre 23/08 e 04/09 de 2026, zero
     * resultado possível. Nenhuma espera conserta um dígito verificador — por isso o gate é
     * "não chame", e não "tente de novo mais tarde".
     */
    public static function valido(?string $doc): bool
    {
        $chave = self::normalizar($doc);

        return match (strlen($chave)) {
            11 => Cpf::valido($chave),
            14 => Cnpj::valido($chave),
            default => false,
        };
    }

    /**
     * O GÊMEO EM SQL de `normalizar()`, para as comparações que rodam dentro do Postgres.
     *
     * 🔴 Mudou a regra num lado, mude no outro — é o mesmo pacto do `topbar.js` com o
     * `App\Support\Breadcrumb`. Antes desta peça a expressão
     * `regexp_replace(coalesce(documento, ''), '[^0-9]', '', 'g')` estava escrita à mão em ~25
     * lugares, e todas comiam a letra do CNPJ alfanumérico.
     *
     * Não replica o desempate por DV do lado PHP, e não precisa: o desempate existe para valor
     * com RÓTULO (`"CPF 12345678901"`), que só aparece em entrada de usuário. **Coluna** guarda
     * documento limpo — conferido em 2026-08-30: zero linhas com caractere fora de `[0-9]` em
     * `participantes`, `clientes`, `nfe_consultas`, `cte_consultas` e `efd_retencoes_fonte`.
     *
     * O `upper` acompanha o `strtoupper` de `Cnpj::normalizar()`: sem ele o mesmo documento
     * viraria duas chaves distintas no `group by` e no join.
     */
    public static function sqlChave(string $coluna): string
    {
        return "regexp_replace(upper(coalesce({$coluna}, '')), '[^0-9A-Z]', '', 'g')";
    }

    /**
     * Predicado SQL "esta coluna é um CNPJ".
     *
     * 🔴 Substitui `length(regexp_replace(…, '[^0-9]', …)) = 14`, que era o gêmeo do bug do
     * `ehCnpj()`: um CNPJ alfanumérico mede 10 ou 11 depois do strip numérico e **sumia** do
     * filtro — ou, pior, entrava na contagem de CPF.
     */
    public static function sqlEhCnpj(string $coluna): string
    {
        return 'length('.self::sqlChave($coluna).') = 14';
    }

    /** Predicado SQL "esta coluna é um CPF". CPF não tem letra, mas a chave é a mesma. */
    public static function sqlEhCpf(string $coluna): string
    {
        return 'length('.self::sqlChave($coluna).') = 11';
    }

    /** Predicado SQL "esta coluna tem documento utilizável" — CPF ou CNPJ. */
    public static function sqlEhDocumento(string $coluna): string
    {
        return 'length('.self::sqlChave($coluna).') in (11, 14)';
    }

    /** Máscara XXX.XXX.XXX-XX (CPF) ou XX.XXX.XXX/XXXX-XX (CNPJ); tamanho fora dos dois devolve o valor original. */
    public static function formatar(?string $doc): ?string
    {
        if (! $doc) {
            return $doc ?: null;
        }

        return match (true) {
            self::ehCpf($doc) => Cpf::formatar($doc),
            self::ehCnpj($doc) => Cnpj::formatar($doc),
            default => $doc,
        };
    }

    /**
     * Rótulo de regularidade quando não há classificação/consulta: `LABEL_CPF` para CPF,
     * senão o padrão da tela ("não consultado", "nunca consultado", …).
     */
    public static function rotuloSemConsulta(?string $doc, string $padrao = 'não consultado'): string
    {
        return self::ehCpf($doc) ? self::LABEL_CPF : $padrao;
    }
}
