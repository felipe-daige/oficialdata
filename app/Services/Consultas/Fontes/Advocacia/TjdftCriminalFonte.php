<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJDFT · "Certidão de Nada Consta" CRIMINAL (`tipo_certidao` `CRIMINAL` na API do NUCER).
 *
 * Título do PDF real emitido em 2026-09-15 sobre o CNPJ da casa (selo
 * `2026.CTD.3KGA.AEDO.7WPU.I4VM.CPZ0`): *"CERTIDÃO NEGATIVA DE DISTRIBUIÇÃO (AÇÕES CRIMINAIS) —
 * 1ª e 2ª Instâncias"*. Aceita CNPJ sem pedir filiação (a origem só exige mãe/pai para PF).
 *
 * 🔴 **"Negativa" aqui NÃO quer dizer "não tem processo criminal".** A carta de serviço do tribunal
 * é explícita: *"A certidão criminal será negativa se não houver sentença condenatória criminal
 * transitada em julgado ou se o processo tiver sido arquivado."* Alvo com inquérito aberto, termo
 * circunstanciado ou ação penal EM CURSO recebe certidão NEGATIVA. É a mesma classe de armadilha de
 * [[project-falso-nada-consta-lista]] e [[project-nada-consta-nao-e-sem-resultado]], e por isso está
 * no card com peso 4 — quem compra due diligence precisa ler isso ANTES, não depois.
 * O que a certidão VARRE, por outro lado, é largo: termos circunstanciados, inquéritos e processos
 * criminais dos Tribunais do Júri, Varas Criminais, Entorpecentes, Delitos de Trânsito, Execuções
 * Penais e Penas Alternativas, Infância e Juventude, Falências, Juizados Especiais Criminais,
 * Violência Doméstica e Auditoria Militar, mais os órgãos de 2ª instância.
 *
 * ⚠️ **Existe porque a Certidão Nacional Criminal NÃO cobre CNPJ.** A Res. CNJ 665/2025 manda
 * descontinuar as criminais estaduais (art. 11-12) e a §3.4 da spec proíbe construí-las — mas a CNC
 * é baseada em Registro Federal BIOMÉTRICO, logo pessoa física. Para o alvo PJ, que é a demanda
 * deste vertical, a CNC não substitui nada. `aceitaPessoa()` devolve só PJ também por isto: para PF
 * o caminho certo é a CNC no Gov.br, não esta fonte.
 */
class TjdftCriminalFonte extends TjdftDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjdft_criminal';
    }

    protected function tipoCertidao(): string
    {
        return 'CRIMINAL';
    }

    /**
     * `AÇÕES CRIMINAIS` como o extrator o entrega (acento vira `?`), ancorado nas pontas para NÃO
     * casar com `ESPECIAL - AÇÕES CÍVEIS E CRIMINAIS`, que é outro documento da mesma origem.
     */
    protected function natureza(): string
    {
        return '/^A..ES\s+CRIMINAIS$/u';
    }

    protected function objeto(): string
    {
        return 'ações criminais';
    }

    /**
     * Nenhuma — e o `null` é uma AFIRMAÇÃO, não uma omissão.
     *
     * A carta de serviço restringe ao polo passivo a cível e a de falências; da criminal ela diz
     * "em nome da pessoa a respeito da qual foi solicitada a certidão", sem recorte de polo (no
     * crime, o lado que importa é o réu por natureza). Repetir aqui a ressalva da cível faria o
     * cliente descartar como "meio quadro" uma certidão que é o quadro inteiro.
     */
    protected function ressalvaPolo(): ?string
    {
        return null;
    }
}
