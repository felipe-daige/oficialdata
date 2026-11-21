{{--
    TEXTO da Política de Privacidade — sem chrome, sem CTA, sem breadcrumb.
    Fonte ÚNICA: incluído pela página pública (/privacidade) E pelo leitor em modal
    dentro do app (App\Support\DocumentoLegal). Editar aqui muda os dois de uma vez.
    Ao mudar o texto: subir `legal.privacy_version` e `legal.privacy_vigente_desde`
    em config/legal.php — é o bump que dispara o re-aceite de todo mundo.
--}}
@php($comIa = version_compare((string) config('legal.privacy_version'), '1.2', '>='))
<div class="space-y-6 text-sm text-gray-700 leading-relaxed">
    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">1. Dados coletados</p>
        <p>Podemos coletar dados informados diretamente por você, como nome, e-mail, telefone e informações enviadas por formulários, além de dados técnicos básicos como endereço IP, navegador, páginas acessadas e data/hora da interação.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">2. Finalidades</p>
        <p>Utilizamos esses dados para responder contatos comerciais, identificar interesse em nossos serviços, melhorar a navegação, proteger o ambiente contra abuso e dar continuidade a conversas iniciadas por você com a OficialData.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">3. Base legal e retenção</p>
        <p>O tratamento pode ocorrer com base em consentimento, execução de procedimentos preliminares à contratação, legítimo interesse e cumprimento de obrigações legais ou regulatórias. Os dados são mantidos pelo período necessário para cumprir essas finalidades e exigências aplicáveis.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">4. Compartilhamento</p>
        <p>A OficialData não comercializa dados pessoais. O compartilhamento pode ocorrer com fornecedores de infraestrutura, atendimento, segurança, analytics, {{ $comIa ? 'provedores de inteligência artificial ' : '' }}ou parceiros operacionais, sempre dentro do necessário para prestação do serviço ou cumprimento de obrigação legal.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">5. Segurança</p>
        <p>Adotamos medidas administrativas e técnicas razoáveis para reduzir risco de acesso não autorizado, perda, alteração ou divulgação indevida de dados. Ainda assim, nenhum ambiente é completamente imune a incidentes.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">6. Direitos do titular</p>
        <p>Você pode solicitar confirmação de tratamento, acesso, correção, anonimização quando cabível, revogação de consentimento e demais direitos previstos na LGPD, observadas as hipóteses legais aplicáveis. Quem já tem conta exerce esses direitos direto no Centro de Privacidade, dentro da plataforma.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">7. Registro do consentimento</p>
        <p>Guardamos a trilha dos seus consentimentos — qual documento, qual versão, data, endereço IP e navegador usados no aceite. Essa trilha é somente de acréscimo, fica disponível para você no Centro de Privacidade e pode ser baixada em PDF, JSON ou planilha a qualquer momento.</p>
    </div>

    <div>
        <p class="text-sm font-semibold text-gray-500 mb-2">8. Contato para privacidade</p>
        <p>Solicitações relacionadas à privacidade podem ser enviadas para <a href="mailto:{{ \App\Support\Marca::emailContato() }}" class="hover:underline" style="color: var(--ui-action)">{{ \App\Support\Marca::emailContato() }}</a> ou pelo WhatsApp <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" class="hover:underline" style="color: var(--ui-action)">{{ config('support.comercial_telefone') }}</a>.</p>
    </div>

    @if($comIa)
        <div id="assistente-ia">
            <p class="text-sm font-semibold text-gray-500 mb-2">9. Assistente de IA (Clara)</p>
            <p>Quando você usa a Clara, o texto que você escreve e os dados da sua conta necessários para responder são enviados à OpenAI, que atua como operadora: processa o pedido para gerar a resposta, não guarda a conversa em seu sistema por nossa configuração e não usa o conteúdo para treinar modelos. A conversa fica guardada na sua conta, e excluí-la apenas a esconde da sua lista. A equipe da OficialData pode ler conversas para corrigir erros e dar suporte, e cada leitura fica registrada em trilha de auditoria. Evite enviar senhas, dados de saúde ou outros dados sensíveis.</p>
        </div>
    @endif
</div>
