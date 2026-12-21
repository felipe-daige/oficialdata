<?php

namespace App\Support\Investigacao;

use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Monitoramento\NumeroCnj;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\TelefoneBr;

/** Espelho de public/js/estudio-alvo.js. A entrada inteira deve representar um só alvo. */
final class ReconhecerAlvo
{
    public static function reconhecer(string $texto): array
    {
        $texto = trim(preg_replace('/[^\S\r\n\t]+/u', ' ', str_replace("\u{FEFF}", ' ', $texto)));
        $valor = preg_replace('/\s+/u', ' ', $texto);
        if ($valor === '') {
            return self::erro($valor, 'O campo está vazio. Digite ou cole um alvo.');
        }
        if (preg_match('/[\r\n;,\t]/', $texto)) {
            return self::erro($valor, 'Há mais de um item. Use o cadastro em lote ou envie um por vez.');
        }
        if (str_contains($valor, '@')) {
            return self::email($valor);
        }
        if (preg_match('/^\p{L}[\p{L}\p{M}]*(?: \p{L}[\p{L}\p{M}]*)+$/u', $valor)) {
            return ['tipo' => 'nome', 'valor' => $valor];
        }
        if (preg_match('/^[a-z]{3}[ -]?\d[a-z0-9]\d{2}$/i', $valor)) {
            return self::placa(strtoupper(str_replace(['-', ' '], '', $valor)));
        }

        // "CPF 123.456.789-44" viraria o CNPJ de DV válido CPF12345678944.
        if (preg_match('/^(?:cpf|cnpj|cnj)(?: +| *: *)[a-z0-9*]/i', $valor)) {
            return self::erro($valor, 'Remova o rótulo antes do número. Cole apenas o CPF, CNPJ ou CNJ completo.');
        }
        if (preg_match('/^\*{3}\.?\d{3}\.?\d{3}-?\*{2}$/', $valor)) {
            return self::erro($valor, 'O CPF está mascarado. Informe os 11 números para cadastrar a pessoa.');
        }

        // Nunca arrancar letras para tentar um CPF quando o DV de um CNPJ não fecha.
        $chave = strtoupper(str_replace(['.', '/', '-', ' '], '', $valor));
        if ((preg_match('/^[A-Z0-9]{14}$/', $chave) && preg_match('/\d/', $chave)) || str_contains($valor, '/')) {
            if (! preg_match('/^[A-Z0-9]{12}\d{2}$/', $chave)) {
                return self::erro($valor, 'O CNPJ precisa de 14 posições. Confira as 12 letras ou números e os dois dígitos finais.');
            }

            return Cnpj::valido($chave)
                ? ['tipo' => 'cnpj', 'valor' => $chave]
                : self::erro($valor, 'Os dígitos do CNPJ não conferem. Confira os dois últimos números.');
        }

        if (preg_match('/^[\d. -]+$/', $valor) && strlen($chave) >= 18) {
            if (strlen($chave) !== 20) {
                return self::erro($valor, 'O número CNJ precisa de 20 dígitos. Confira se copiou o processo inteiro.');
            }
            if (! NumeroCnj::dvValido($chave)) {
                return self::erro($valor, 'Os dígitos do processo não conferem. Confira os dois números após o hífen do CNJ.');
            }
            $segmento = $chave[13].'.'.substr($chave, 14, 2);

            return ['tipo' => 'processo', 'valor' => $chave, 'tribunal' => TribunalCnj::sigla($segmento)];
        }

        if (preg_match('/^\+?[\d(). -]+$/', $valor)) {
            return self::cpfOuTelefone($valor);
        }
        if (preg_match('/^[a-z]{3}[ -]?\d/i', $valor)) {
            return self::erro($valor, 'A sequência da placa não confere. Use ABC-1234 ou ABC1C34.');
        }
        if (preg_match('/^\p{L}/u', $valor)) {
            return self::erro($valor, 'O nome precisa de duas ou mais palavras. Use apenas letras e espaços.');
        }

        return self::erro($valor, 'Não reconheci o formato. Cole o dado completo, sem rótulo ou partes ocultas.');
    }

    private static function cpfOuTelefone(string $valor): array
    {
        $digitos = Cpf::digitos($valor);
        $tamanho = strlen($digitos);
        $pais = str_starts_with($digitos, '55') && in_array($tamanho, [12, 13], true);
        $soDigitos = $valor === $digitos;
        $telefoneExplicito = $pais || strpbrk($valor, '+()') !== false
            || preg_match('/- ?\d{4}$/', $valor)
            || (! $soDigitos && preg_match('/^\d{2}[. -]?(?:\d ?)?\d{4}[. ]?\d{4}$/', $valor));
        if (preg_match('/^\d{4,5}-\d{4}$/', $valor)) {
            return self::erro($valor, 'Informe o DDD antes do número do telefone.');
        }
        if (str_starts_with($valor, '+') && ! $pais) {
            return self::erro($valor, 'O telefone brasileiro usa +55. Confira o código do país, o DDD e o número.');
        }
        if (! $telefoneExplicito && $tamanho >= 12) {
            return self::erro($valor, 'O CNPJ precisa de 14 posições. Confira as 12 letras ou números e os dois dígitos finais.');
        }
        if (! $telefoneExplicito && str_contains($valor, '.') && $tamanho !== 11) {
            return self::erro($valor, 'O CPF precisa de 11 dígitos. Confira se copiou todos os números.');
        }

        $cpf = ! $telefoneExplicito && Cpf::valido($digitos) ? ['tipo' => 'cpf', 'valor' => $digitos] : null;
        $numero = TelefoneBr::canonico($digitos);
        $ddd = substr($numero, 0, 2);
        $celular = TelefoneBr::ehCelular($numero);
        $fixo = preg_match('/^\d{2}[2-5]\d{7}$/', $numero);
        $repetido = preg_match('/^(\d)\1+$/', $numero);
        if (($soDigitos || $telefoneExplicito) && ($celular || $fixo) && TelefoneBr::dddValido($ddd) && ! $repetido) {
            $telefone = ['tipo' => 'telefone', 'valor' => $numero, 'subtipo' => $celular ? 'celular' : 'fixo'];
            if ($cpf) {
                return ['ambiguo' => true, 'valor' => $digitos, 'candidatos' => [$cpf, $telefone]];
            }

            return $telefone;
        }
        if ($cpf) {
            return $cpf;
        }
        if ($tamanho === 11 && ! $telefoneExplicito && (! $celular || ! $soDigitos || $repetido)) {
            return self::erro($valor, 'O dígito final do CPF não confere. Confira os dois últimos números.');
        }
        if (strlen($numero) < 10 || strlen($numero) > 11) {
            return self::erro($valor, 'Faltam ou sobram números. Informe o DDD e mais 8 ou 9 dígitos ou o CPF completo.');
        }
        if (! TelefoneBr::dddValido($ddd)) {
            return self::erro($valor, "O DDD $ddd não existe. Confira os dois primeiros números do telefone.");
        }

        return self::erro($valor, 'O início do telefone não confere. Após o DDD, use 9 para celular ou 2 a 5 para fixo.');
    }

    private static function placa(string $valor): array
    {
        $antiga = ctype_digit($valor[4]);
        $letras = 'ABCDEFGHIJ';
        $posicao = strpos($letras, $valor[4]);
        $troca = $antiga ? $letras[(int) $valor[4]] : ($posicao === false ? null : (string) $posicao);

        return [
            'tipo' => 'placa', 'valor' => $valor, 'formato' => $antiga ? 'antiga' : 'mercosul',
            'equivalente' => $troca === null ? null : substr_replace($valor, $troca, 4, 1),
        ];
    }

    private static function email(string $valor): array
    {
        $partes = explode('@', $valor);
        $local = $partes[0];
        if (count($partes) !== 2 || strlen($local) > 64 || ! preg_match("/^[a-z0-9!#$%&'*+\/=?^_`{|}~-]+(?:\.[a-z0-9!#$%&'*+\/=?^_`{|}~-]+)*$/i", $local)) {
            return self::erro($valor, 'Confira o texto antes do @. Use um único @ e não deixe espaços ou pontos seguidos.');
        }
        if (strlen($valor) > 254 || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $partes[1])) {
            return self::erro($valor, 'Confira o domínio depois do @. Use um endereço como nome@exemplo.com.br.');
        }

        return ['tipo' => 'email', 'valor' => strtolower($valor)];
    }

    private static function erro(string $valor, string $erro): array
    {
        return compact('valor', 'erro');
    }

    /** @return list<array> Preserva a primeira grafia de cada alvo, inclusive entre placas equivalentes. */
    public static function reconhecerLista(string $texto, bool $lote = false): array
    {
        $itens = [];
        foreach (preg_split('/[\r\n;,\t]+/', $texto) as $parte) {
            if (preg_match('/^[\s\x{FEFF}]*$/u', $parte)) {
                continue;
            }
            $item = self::reconhecer($parte);
            // O mesmo CPF pode vir com e sem máscara. Só o lote resolve a ambiguidade.
            $tipo = $item['tipo'] ?? (isset($item['ambiguo']) ? 'cpf' : 'entrada');
            $chave = ($item['formato'] ?? null) === 'antiga' ? $item['equivalente'] : $item['valor'];
            $id = $tipo.':'.mb_strtolower($chave);
            if ($lote && isset($item['ambiguo'])) {
                $itens[$id] = ['tipo' => 'cpf', 'valor' => $item['valor'], 'aviso' => 'Também vale como celular'];
            } else {
                $itens[$id] ??= $item;
            }
        }

        return array_values($itens);
    }
}
