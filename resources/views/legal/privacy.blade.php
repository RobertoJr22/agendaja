@php($op = config('agendaja.operator'))

<x-legal-page title="Política de privacidade">
    <section>
        <p>
            Esta política explica que dados pessoais o {{ config('app.name') }} trata, para quê e quais são os seus direitos,
            de acordo com a Lei n.º 22/11, de 17 de junho (Lei da Proteção de Dados Pessoais de Angola).
        </p>
    </section>

    <section>
        <h2>1. Quem é responsável</h2>
        <ul>
            <li><strong>Dados dos clientes de um negócio:</strong> o responsável é o <strong>negócio</strong> onde fez a marcação. O {{ config('app.name') }} trata esses dados por conta do negócio, só para gerir as marcações.</li>
            <li><strong>Dados das contas dos negócios:</strong> o responsável é {{ $op['name'] }} ({{ $op['address'] }}).</li>
        </ul>
    </section>

    <section>
        <h2>2. Que dados tratamos</h2>
        <ul>
            <li><strong>Clientes:</strong> nome, telefone, email (opcional), marcações (serviços, dia, hora, profissional), observações que escreva, mensagens trocadas com o negócio, chegadas, atrasos, multas, pagamentos registados e faltas.</li>
            <li><strong>Negócios:</strong> nome do dono, email, palavra-passe (guardada de forma cifrada), dados do negócio, serviços, horários e equipa.</li>
            <li><strong>Dados técnicos:</strong> endereço IP e dados de sessão, para manter a sessão iniciada e proteger contra abusos.</li>
        </ul>
    </section>

    <section>
        <h2>3. Para que usamos os dados</h2>
        <ul>
            <li>Criar e gerir marcações, e mostrar ao negócio a sua agenda.</li>
            <li>Enviar, por email e por SMS ou WhatsApp, confirmações, lembretes, remarcações, cancelamentos e mensagens sobre a marcação.</li>
            <li>Enviar por SMS ou WhatsApp o código para entrar na conta com o telefone.</li>
            <li>Se escolher entrar com Google, recebemos do Google apenas o seu nome, o email e um identificador da conta. Não recebemos a palavra-passe nem outros dados da conta Google.</li>
            <li>Aplicar as regras do negócio: limite de marcações por telefone, contagem de faltas e bloqueio.</li>
            <li>Manter a plataforma segura e a funcionar.</li>
        </ul>
        <p class="mt-2">Não vendemos dados, não os usamos para publicidade e não fazemos perfis para fins comerciais.</p>
    </section>

    <section>
        <h2>4. Com quem partilhamos</h2>
        <ul>
            <li>Com o <strong>negócio</strong> onde fez a marcação. Cada negócio só vê os dados dos seus próprios clientes.</li>
            <li>Com fornecedores técnicos que nos prestam serviços (alojamento do servidor, envio de emails e envio de SMS/WhatsApp), só na medida necessária e com obrigação de confidencialidade.</li>
            <li>Com autoridades, quando a lei o exigir.</li>
        </ul>
    </section>

    <section>
        <h2>5. Durante quanto tempo</h2>
        <p>
            Os dados das marcações ficam guardados enquanto a conta do negócio existir, para o negócio ter o histórico dos seus clientes.
            Quando o negócio apaga a conta, os dados dos seus clientes são apagados.
            Os dados de sessão são apagados automaticamente pouco depois de terminar a sessão.
        </p>
    </section>

    <section>
        <h2>6. Cookies</h2>
        <p>Usamos apenas os cookies necessários para a plataforma funcionar (sessão e proteção de formulários). Não usamos cookies de publicidade nem de análise.</p>
    </section>

    <section>
        <h2>7. Segurança</h2>
        <p>
            A ligação é cifrada (HTTPS), as palavras-passe são guardadas cifradas e o link privado de cada marcação é uma chave longa e difícil de adivinhar.
            Não partilhe esse link com quem não deve ver a sua marcação.
        </p>
    </section>

    <section>
        <h2>8. Os seus direitos</h2>
        <p>Pode pedir para aceder aos seus dados, corrigi-los ou apagá-los, e opor-se ao seu tratamento:</p>
        <ul>
            <li><strong>Se é cliente:</strong> contacte o negócio onde fez a marcação. Se não obtiver resposta, escreva-nos.</li>
            <li><strong>Se é um negócio:</strong> altere os dados nas definições da conta, apague a conta, ou escreva-nos.</li>
        </ul>
        <p class="mt-2">Também pode apresentar queixa à Agência de Proteção de Dados (APD).</p>
    </section>

    <section>
        <h2>9. Contacto</h2>
        <p>{{ $op['name'] }} · <a href="mailto:{{ $op['email'] }}">{{ $op['email'] }}</a></p>
    </section>
</x-legal-page>
