<?php

namespace App\Support\Landing;

/** Exemplos de uso da home e capas conceituais dos recursos futuros. */
final class DemonstracoesPublicas
{
    public static function all(): array
    {
        return [
            'consultas' => [
                'nome' => 'Consultas',
                'titulo' => 'Antes de decidir, tenha informação.',
                'resumo' => 'Escolha as fontes, confira os resultados e leve seu relatório.',
                'destino' => 'consultas',
                'futura' => false,
                'video' => 'images/demonstracoes/consulta-comercial-desktop-f7319bcd78.mp4',
                'poster' => 'images/demonstracoes/consulta-comercial-desktop-f7319bcd78.webp',
                'video_mobile' => 'images/demonstracoes/consulta-comercial-mobile-e9b53ae9d8.mp4',
                'poster_mobile' => 'images/demonstracoes/consulta-comercial-mobile-e9b53ae9d8.webp',
            ],
            'investigacao' => [
                'nome' => 'Investigação',
                'titulo' => 'Uma pista abre novos caminhos.',
                'resumo' => 'Conecte pessoas, empresas e bens; examine os documentos e organize os achados.',
                'destino' => 'investigacao',
                'futura' => false,
                'video' => 'images/demonstracoes/investigacao-comercial-desktop-04c2b318a4.mp4',
                'poster' => 'images/demonstracoes/investigacao-comercial-desktop-04c2b318a4.webp',
                'video_mobile' => 'images/demonstracoes/investigacao-comercial-mobile-fef0889ba1.mp4',
                'poster_mobile' => 'images/demonstracoes/investigacao-comercial-mobile-fef0889ba1.webp',
            ],
            'calculos' => [
                'nome' => 'Cálculos jurídicos',
                'titulo' => 'Do valor original ao PDF.',
                'resumo' => 'Veja um exemplo: escolha o cálculo, confira o resultado e leve o PDF para compartilhar.',
                'destino' => 'calculadoras',
                'futura' => false,
                'video' => 'images/demonstracoes/calculos-comercial-desktop-d769454a3f.mp4',
                'poster' => 'images/demonstracoes/calculos-comercial-desktop-d769454a3f.webp',
                'video_mobile' => 'images/demonstracoes/calculos-comercial-mobile-4f09246412.mp4',
                'poster_mobile' => 'images/demonstracoes/calculos-comercial-mobile-4f09246412.webp',
            ],
            'processos' => [
                'nome' => 'Processos',
                'titulo' => 'Seu caso muda. Acompanhe o caminho.',
                'resumo' => 'Encontre por número, CPF/CNPJ ou OAB, acompanhe movimentações e leve o histórico em PDF.',
                'destino' => 'monitoramento',
                'futura' => false,
                'video' => 'images/demonstracoes/processos-comercial-desktop-11c69d1c0c.mp4',
                'poster' => 'images/demonstracoes/processos-comercial-desktop-11c69d1c0c.webp',
                'video_mobile' => 'images/demonstracoes/processos-comercial-mobile-fec335021c.mp4',
                'poster_mobile' => 'images/demonstracoes/processos-comercial-mobile-fec335021c.webp',
            ],
            'gestao' => [
                'nome' => 'Gestão do escritório',
                'titulo' => 'Da tarefa à entrega.',
                'resumo' => 'Delegue, organize as etapas, acompanhe o tempo e revise a entrega com sua equipe.',
                'destino' => 'escritorio',
                'futura' => false,
                'video' => 'images/demonstracoes/gestao-comercial-desktop-4c612a110c.mp4',
                'poster' => 'images/demonstracoes/gestao-comercial-desktop-4c612a110c.webp',
                'video_mobile' => 'images/demonstracoes/gestao-comercial-mobile-e73b4a16a7.mp4',
                'poster_mobile' => 'images/demonstracoes/gestao-comercial-mobile-e73b4a16a7.webp',
            ],
            'relatorios' => [
                'nome' => 'Relatórios',
                'titulo' => 'O caso organizado em um documento.',
                'resumo' => 'Escolha o relatório, informe o alvo e a cobertura, acompanhe a diligência e receba o PDF.',
                'destino' => 'relatorios',
                'futura' => false,
                'video' => 'images/demonstracoes/relatorios-comercial-desktop-0f10a7c974.mp4',
                'poster' => 'images/demonstracoes/relatorios-comercial-desktop-0f10a7c974.webp',
                'video_mobile' => 'images/demonstracoes/relatorios-comercial-mobile-35e574c677.mp4',
                'poster_mobile' => 'images/demonstracoes/relatorios-comercial-mobile-35e574c677.webp',
            ],
            'ia' => [
                'nome' => 'IA jurídica',
                'titulo' => 'Mais espaço para pensar.',
                'resumo' => 'Apoio para pesquisar jurisprudência, analisar e escrever.',
                'destino' => null,
                'futura' => true,
                'video' => null,
            ],
            'presenca' => [
                'nome' => 'Presença e atendimento',
                'titulo' => 'Do primeiro contato à conversa.',
                'resumo' => 'Site para seu escritório e atendimento conectado pelo WhatsApp.',
                'destino' => null,
                'futura' => true,
                'video' => null,
            ],
        ];
    }
}
