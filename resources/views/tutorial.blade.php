<x-app titulo="Tutorial">
    <h1>Tutorial do sistema</h1>
    <p class="mb-4 text-suave">Guia da equipe da oficina, do primeiro acesso ao fechamento do caixa.</p>
    <nav class="mb-6 flex flex-wrap gap-2" aria-label="Tópicos do tutorial">
        <a class="btn btn-sm" href="#primeiro-acesso">Primeiro acesso e equipe</a>
        <a class="btn btn-sm" href="#agenda">Agenda e lembretes</a>
        <a class="btn btn-sm" href="#whatsapp">WhatsApp automático</a>
        <a class="btn btn-sm" href="#pedidos">Pedidos de agendamento</a>
        <a class="btn btn-sm" href="#area-cliente">Área do cliente</a>
        <a class="btn btn-sm" href="#atendimento">Atendimento</a>
        <a class="btn btn-sm" href="#pendencias">Pendências de hoje</a>
        <a class="btn btn-sm" href="#corrigir-os">Corrigir OS ou pagamento</a>
        <a class="btn btn-sm" href="#cobranca">Cobrar o que ficou a receber</a>
        <a class="btn btn-sm" href="#caixa">Caixa</a>
        <a class="btn btn-sm" href="#produtos">Produtos e estoque</a>
        <a class="btn btn-sm" href="#bancos">Bancos</a>
        <a class="btn btn-sm" href="#pix">Pix manual</a>
        <a class="btn btn-sm" href="#conciliacao">Conciliação</a>
        <a class="btn btn-sm" href="#notas-fiscais">Notas fiscais</a>
        <a class="btn btn-sm" href="#historico-antigo">Histórico do sistema antigo</a>
        <a class="btn btn-sm" href="#instalar-app">App no celular</a>
        <a class="btn btn-sm" href="#email">E-mail da oficina</a>
        <a class="btn btn-sm" href="#acesso-suporte">Ajuda com o acesso</a>
    </nav>

    <div class="mb-5 space-y-4">
        <section id="primeiro-acesso" class="card card-corpo">
            <h2>Primeiro acesso e equipe</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Entre com o e-mail e a senha que o responsável pela oficina criou para você.</li>
                <li>Na conta da oficina, abra <strong>Empresa</strong> para conferir identificação, endereço, contato e regras como capacidade da Agenda.</li>
                <li>Em <strong>Usuários → Novo usuário</strong>, informe nome, e-mail e senha inicial. Escolha o perfil adequado, como <strong>Consultor / recepção</strong>, <strong>Mecânico</strong>, <strong>Caixa</strong> ou <strong>Estoquista</strong>, e mantenha <strong>Acesso ativo</strong> marcado para quem precisa entrar.</li>
                <li>Use uma conta por pessoa. Para trocar o próprio acesso, use <strong>Senha</strong> no menu. Para alterar o perfil ou desativar alguém, use <strong>Usuários → Editar</strong>.</li>
            </ol>
            @can('usuarios.gerenciar')<a class="btn btn-sm mt-3" href="{{ route('usuarios.index') }}">Abrir Usuários</a>@endcan
        </section>
        <section id="agenda" class="card card-corpo">
            <h2>Agenda e lembretes</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Em <strong>Agenda</strong>, clique em <strong>+ Agendar</strong> no dia desejado. Selecione um cliente ou escreva o nome de quem ainda não tem cadastro. Informe serviço, data, hora e duração.</li>
                <li>Embaixo de cada dia aparecem também as <strong>entregas previstas</strong> das OS abertas (azul), as <strong>revisões preventivas</strong> que vencem no dia (amarelo, clique para agendar) e os <strong>aniversários</strong> dos clientes (vermelho, com botão de Parabéns pelo WhatsApp).</li>
                <li>Use <strong>Confirmou</strong> quando o cliente confirmar, <strong>Chegou</strong> ao receber o veículo e <strong>Não veio</strong> para registrar a falta. Se o veículo já estiver vinculado, use <strong>Chegou: abrir OS</strong> para abrir a ordem.</li>
                <li>Em <strong>Catálogo de serviços</strong>, informe o prazo de revisão nos serviços que precisam de retorno. Ao entregar o veículo, o AutoConfiança gera o lembrete para os serviços aplicáveis.</li>
                <li>Em <strong>Lembretes de revisão</strong> ficam as trocas de óleo e revisões que estão vencendo. Com o WhatsApp automático ligado, o sistema avisa o cliente sozinho (veja o próximo tópico). Use <strong>Agendar</strong> para marcar o retorno quando o cliente pedir. Sem o WhatsApp automático, clique em <strong>Abrir WhatsApp</strong>, envie a mensagem pronta e depois clique em <strong>Confirmar envio</strong>.</li>
                <li>Um dia antes de cada agendamento, o cliente recebe um lembrete pelo WhatsApp e pode responder <strong>SIM</strong> para confirmar. Quem responde pedindo outro dia aparece em <strong>Pedidos de agendamento</strong>.</li>
            </ol>
            @can('agenda.ver')
                <div class="mt-3 flex flex-wrap gap-2">
                    <a class="btn btn-sm" href="{{ route('agenda.index') }}">Abrir Agenda</a>
                    <a class="btn btn-sm" href="{{ route('lembretes.index') }}">Ver lembretes</a>
                </div>
            @endcan
        </section>
        <section id="whatsapp" class="card card-corpo">
            <h2>WhatsApp automático</h2>
            <p class="mt-2">O sistema usa o WhatsApp da oficina para avisar os clientes. Ele <strong>não conversa</strong> com o cliente: só envia avisos e entende algumas respostas. O resto da conversa continua no celular da oficina, como sempre.</p>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li><strong>O que ele envia:</strong> lembretes de troca de óleo e revisão (todo dia às 9h), lembrete na véspera do agendamento, resposta a pedidos de horário e o código de acesso da área do cliente.</li>
                <li><strong>O que ele entende:</strong> <strong>SIM</strong> confirma o agendamento; pedir outro dia vira um pedido de agendamento; responder a um lembrete de revisão vira um pedido para a recepção ligar; <strong>PARAR</strong> faz o cliente deixar de receber mensagens automáticas.</li>
                <li>Em <strong>WhatsApp</strong> no menu você vê se está <strong>conectado</strong>, as <strong>mensagens recebidas</strong> (com o que o sistema fez com cada uma) e as <strong>mensagens enviadas</strong> (Enviada, Entregue, Lida ou Falhou). "Só registrada" quer dizer que a mensagem não era resposta a um aviso: responda pelo celular.</li>
                <li>Se aparecer <strong>Desconectado</strong> no painel, o responsável abre <strong>WhatsApp → Conectar WhatsApp (QR Code)</strong> e lê o código com o celular da oficina, em <strong>Aparelhos conectados</strong>. As mensagens que falharam são reenviadas quando ele volta.</li>
                <li>Para não correr risco de bloqueio, o sistema manda poucas mensagens atrasadas por dia, com pausa entre elas, e só para quem deixou o WhatsApp no cadastro. Não use o número da oficina para mandar propaganda em massa.</li>
            </ol>
            @can('agenda.ver')<a class="btn btn-sm mt-3" href="{{ route('whatsapp.index') }}">Abrir WhatsApp</a>@endcan
        </section>
        <section id="pedidos" class="card card-corpo">
            <h2>Pedidos de agendamento</h2>
            <p class="mt-2">Os pedidos de horário chegam por três caminhos: o formulário do <strong>site</strong>, o <strong>portal do cliente</strong> e as respostas no <strong>WhatsApp</strong>. Todos aparecem no alto da <strong>Agenda</strong>, em <strong>Pedidos de agendamento</strong>, com a origem e o telefone.</p>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Ligue ou chame o cliente no WhatsApp para combinar, se precisar.</li>
                <li>Escolha a data e o horário no pedido e confirme. O agendamento entra na Agenda e, quando houver WhatsApp, o cliente recebe a confirmação.</li>
                <li>Pedido sem cliente cadastrado traz nome, telefone e placa digitados no site: cadastre na chegada do carro.</li>
            </ol>
            @can('agenda.ver')<a class="btn btn-sm mt-3" href="{{ route('agenda.index') }}">Abrir Agenda</a>@endcan
        </section>
        <section id="area-cliente" class="card card-corpo">
            <h2>Área do cliente (pelo site)</h2>
            <p class="mt-2">No site da oficina, o cliente clica em <strong>Área do cliente</strong>, digita o celular que deixou na oficina e recebe um <strong>código de 6 dígitos pelo WhatsApp</strong>. Com o código, ele vê os carros, as OS, os orçamentos, as garantias e as próximas revisões.</p>
            <p class="mt-2">Por isso é importante deixar o <strong>WhatsApp do cliente correto</strong> no cadastro. Sem celular cadastrado, ele não recebe o código; nesse caso, envie o link do portal pela OS (botão <strong>Portal do cliente</strong>).</p>
        </section>
    </div>
    <ol class="space-y-4">
        <li id="atendimento" class="card card-corpo">
            <h2>1. Receba o veículo</h2>
            <p class="mt-2">Na Recepção, toque em <strong>Fotografar placa</strong> ou digite a placa. Confira o texto e toque em <strong>Buscar placa</strong>. Se o veículo já estiver cadastrado, a ficha mostra o cliente vinculado, o último km e as visitas recentes. O sistema só reconhece carros do próprio cadastro (e das OS antigas importadas): placa nova é cadastrada à mão, com marca e modelo conforme o documento.</p>
            <p class="mt-2">Na primeira visita, você pode começar em <strong>Recepção → Cadastrar novo cliente</strong>, sem informar placa. Clique em <strong>Salvar e cadastrar veículo</strong> para informar a placa e vincular o veículo ao cliente. Em seguida, atualize o km e abra a ordem de serviço. Para corrigir os dados depois, use <strong>Clientes → Editar</strong>.</p>
            <p class="mt-2">Para cadastrar um carro diretamente, abra <strong>Veículos → Novo veículo</strong>. Informe a placa, selecione o cliente e preencha marca, modelo, versão, motor, ano de fabricação e ano do modelo conforme o documento. As sugestões ajudam a preencher; você também pode digitar valores próprios.</p>
            @can('veiculos.ver')<a class="btn btn-sm mt-3" href="{{ route('recepcao') }}">Abrir Recepção</a>@endcan
        </li>
        <li class="card card-corpo">
            <h2>2. Monte e aprove o orçamento</h2>
            <p class="mt-2">Na OS, descreva o problema e adicione peças e serviços com quantidade e valor. Envie o link do orçamento ao cliente ou registre a aprovação no balcão. Confira quais itens foram aprovados antes de iniciar.</p>
            <p class="mt-2 rounded-md border border-linha bg-white p-3"><strong>OS simples (igual ao sistema antigo):</strong> a OS abre <strong>Em aberto</strong>. Lance as peças e os serviços (não precisa de aprovação do cliente). Quando terminar, clique em <strong>Fechar O.S.</strong>, escolha a forma de pagamento e confirme: a OS é fechada, o pagamento é registrado e, com "Entregar o carro agora" marcado, ela fica <strong>Finalizada</strong>. As formas de pagamento (bandeiras do cartão, PIX, Desconto, Garantia, Uso interno, Pagamento em aberto…) são as cadastradas em <strong>Ajustes → Formas de pagamento</strong>; dá para dividir, por exemplo, parte no PIX e o resto em Desconto. O mecânico usa <strong>Serviço terminado</strong> para deixar a OS fechada esperando o caixa receber. Para voltar a usar orçamento com aprovação do cliente, desmarque <strong>OS simples</strong> em Ajustes → Empresa.</p>
            <p class="mt-2"><strong>Cliente aprovou na hora (balcão ou telefone)?</strong> Não precisa mandar link. No quadro <strong>Próximo passo</strong>, no alto da OS, clique em <strong>Cliente já aprovou</strong>: todos os itens ficam aprovados e a OS vai para <strong>Aprovada</strong>. Se o cliente aprovou só parte, desmarque os itens recusados na lista de serviços e peças e clique em <strong>Registrar aprovação dos marcados</strong>.</p>
            <p class="mt-2"><strong>Serviço que já foi feito?</strong> Lance os itens e clique em <strong>Serviço já feito</strong>. A OS vai direto para <strong>Pronta</strong>. Depois é só <strong>Receber e entregar</strong> e <strong>Entregar carro</strong>. Só na entrega o sistema dá baixa nas peças, lança a comissão e começa a garantia.</p>
            <p class="mt-2">Se o cliente lembrar de algo durante o atendimento, use <strong>Editar OS</strong> para atualizar o relato e as observações. Para cobrar uma peça ou um serviço extra, use <strong>Adicionar peça ou serviço</strong> na OS e registre a aprovação do novo item antes de concluir.</p>
            <p class="mt-2">Use <strong>Conversa interna</strong> na OS para combinar ações entre mecânica, recepção e caixa. Você pode mencionar um perfil da equipe. A lista de OS indica mensagens novas e a conversa tem o botão <strong>Atualizar conversa</strong>.</p>
            <p class="mt-2">Em <strong>Catálogo de serviços</strong>, use <strong>Categorias de serviços</strong> para organizar os serviços. Em <strong>Modelos de OS</strong>, salve combinações de peças e serviços. Na OS, clique em <strong>Aplicar modelo de OS</strong> e confira os itens, as quantidades e os valores antes da aprovação.</p>
            @can('os.ver')<a class="btn btn-sm mt-3" href="{{ route('os.index') }}">Ver ordens de serviço</a>@endcan
        </li>
        <li class="card card-corpo">
            <h2>3. Conclua, receba e entregue</h2>
            <p class="mt-2"><strong>Para finalizar uma OS:</strong> <strong>Marcar como pronto</strong> (ou <strong>Serviço já feito</strong>) → <strong>Receber e entregar</strong> (dinheiro, Pix, cartão, a prazo ou <strong>Pagamento em aberto</strong>, quando o cliente vai acertar depois: vira uma conta a receber em Financeiro) → <strong>Entregar carro</strong>. A OS só fica encerrada como <strong>Entregue</strong> depois do último passo.</p>
            <p class="mt-2"><strong>Orçamento separado:</strong> ao abrir pela placa, clique em <strong>Abrir só orçamento</strong>. Lance peças e serviços, envie pelo WhatsApp se quiser e marque a situação (aguardando, enviado, aprovado, não aprovado). Quando o cliente aprovar, clique em <strong>Gerar O.S.</strong> e ela passa para Em aberto com os mesmos itens. Para achar os orçamentos, use a situação <strong>Orçamentos</strong> na busca de OS.</p>
            <p class="mt-2"><strong>Venda balcão:</strong> para vender peça sem o carro na oficina, clique em <strong>Venda balcão</strong> em Ordens de serviço (ou na Recepção). Lance as peças, clique em <strong>Serviço já feito</strong> e em <strong>Receber e entregar</strong>. O estoque baixa na entrega, igual a uma OS.</p>
            <p class="mt-2">Marque a OS como pronta quando terminar. Registre o pagamento ou a condição a prazo e confirme a entrega. Consulte o histórico na ficha do veículo quando ele voltar.</p>
            <p class="mt-2">Em <strong>Inspeção visual</strong> na OS, registre o componente, a situação e a explicação para o cliente. Você pode associar uma foto enviada na OS e um item do orçamento. Informe data ou quilometragem para trazer a recomendação ao histórico do veículo.</p>
            <p class="mt-2">Em <strong>Laudo de alinhamento e pneus</strong>, registre as medidas antes e depois, o sulco por roda e as recomendações. Marque <strong>Publicar no portal do cliente</strong> quando estiver pronto. Se adicionar itens a uma OS já aprovada, o link separa os itens novos dos já autorizados e mostra a previsão atual de entrega.</p>
            <p class="mt-2">Em um achado marcado para acompanhar ou com atenção imediata, informe a data de contato e clique em <strong>Adicionar à fila de revisões</strong>. Em <strong>Lembretes de revisão</strong>, a equipe pode agendar ou enviar uma mensagem ao cliente que autorizou avisos.</p>
            <p class="mt-2">Em uma OS entregue, use <strong>Garantias e devoluções</strong> para registrar peça ou serviço, fornecedor, prazo e resolução. Em um cliente pessoa jurídica, abra <strong>Extrato mensal da frota</strong> para conferir as OS entregues por placa e valor.</p>
            <p class="mt-2">Na OS, abra <strong>Compras e serviços terceirizados</strong>. Compare cotações de peças aprovadas e vincule o item da nota depois da entrada por XML. Para retífica e outros parceiros, informe custo, responsável, prazo e situação do retorno.</p>
            <p class="mt-2">Em <strong>Garantias e devoluções</strong>, crie a OS de retorno a partir da ocorrência. Registre cortesias com valor zero e envie itens cobrados para aprovação. Use a <strong>Ficha de troca de óleo</strong> para guardar especificação, volume, filtro e quilometragem no histórico do veículo.</p>
            <p class="mt-2">O cliente pode solicitar um horário no portal. A recepção responde em <strong>Agenda → Pedidos de agendamento</strong> e pode criar a OS vinculada ao agendamento na chegada.</p>
            <p class="mt-2">Na retirada, use o botão <strong>Retirada</strong> na OS para registrar o condutor e a autorização antes de entregar o veículo.</p>
            <p class="mt-2">Para compartilhar o acompanhamento, clique em <strong>Portal do cliente</strong> na OS ou na ficha em <strong>Clientes</strong>. Clique em <strong>Criar link do portal</strong> e copie ou envie o link pelo WhatsApp, quando disponível. O cliente abre o link sem senha para ver os veículos, o andamento, os orçamentos disponíveis, as garantias e as próximas revisões. Envie apenas ao titular e use <strong>Desativar</strong> se precisar revogar o acesso.</p>
            @can('caixa.operar')<a class="btn btn-sm mt-3" href="{{ route('caixa.index') }}">Abrir Caixa</a>@endcan
        </li>
        <li id="pendencias" class="card card-corpo">
            <h2>Pendências de hoje</h2>
            <p class="mt-2">No <strong>Início</strong>, a caixa <strong>Pendências de hoje</strong> junta o que está parado e precisa de alguém. Clique na linha para ir direto à tela certa. Cada pessoa só vê o que pode resolver (o mecânico, por exemplo, não vê caixa nem dinheiro).</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li><strong>Caixa aberto desde ontem ou antes:</strong> feche o caixa do dia anterior e abra o de hoje, senão os totais dos dias se misturam.</li>
                <li><strong>Carros prontos esperando entrega:</strong> mostra as placas; fica vermelho quando algum está pronto desde antes de hoje.</li>
                <li><strong>A receber hoje e a receber vencido:</strong> contas de clientes. Dá para cobrar pelo WhatsApp na própria conta.</li>
                <li><strong>Pedidos de agendamento sem resposta</strong> e <strong>clientes que querem remarcar</strong>.</li>
                <li><strong>Clientes com número sem WhatsApp:</strong> o lembrete, o pós-venda ou a cobrança não chegou porque o celular do cadastro não tem WhatsApp (ou está errado). Clique em <strong>Corrigir</strong>, arrume o celular no cadastro do cliente e o sistema volta a enviar no dia seguinte. Enquanto não corrigir, o sistema não fica tentando de novo todo dia.</li>
                <li>Também: OS que passaram da previsão, contas a pagar, estoque mínimo, revisões e pós-venda para avisar e aniversariantes.</li>
            </ul>
            <p class="mt-2">Quando não tem nada, aparece "Tudo em dia por aqui".</p>
        </li>
        <li id="corrigir-os" class="card card-corpo">
            <h2>Corrigir uma OS fechada ou cancelar um pagamento</h2>
            <p class="mt-2"><strong>Faltou uma peça, o valor ficou errado ou precisa mudar o desconto:</strong> abra a OS e clique em <strong>Reabrir para ajustar</strong> (fica ao lado de Entregar carro ou embaixo de "Entregue em"). Escreva o que precisa arrumar e clique em <strong>Reabrir O.S.</strong></p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li>A OS volta para <strong>Em aberto</strong> e aceita itens de novo.</li>
                <li>Se já tinha sido paga, o pagamento é estornado sozinho: aparece riscado na aba <strong>Pagamentos</strong> e o caixa registra a saída. Pagamento em aberto (a receber) só é cancelado, sem mexer no caixa.</li>
                <li>Se o carro já tinha sido entregue, as peças voltam ao estoque e as comissões ainda não pagas saem.</li>
                <li>Depois é só arrumar, clicar em <strong>Fechar O.S.</strong> e receber de novo com o valor certo.</li>
            </ul>
            <p class="mt-2"><strong>Só cancelar um pagamento, sem mexer na OS:</strong> em <strong>Financeiro → Contas a receber</strong>, abra a conta. Se está em aberto, use <strong>Cancelar</strong>. Se já foi recebida, use <strong>Estornar recebimento</strong> e escreva o motivo: o caixa registra a saída.</p>
            <p class="mt-2"><strong>Quem pode:</strong> reabrir a OS, Dono, Gerente e Consultor. Estornar ou cancelar no financeiro, Dono, Gerente e Caixa.</p>
            <p class="mt-2"><strong>Quando não deixa:</strong> OS com nota fiscal emitida (cancele a nota antes) ou com comissão já paga. Para devolver dinheiro em espécie, o caixa precisa estar aberto e ter esse valor; se não tiver, o recebimento é anulado e fica anotado no histórico da OS.</p>
            <p class="mt-2">No caixa aparecem três linhas: o recebimento antigo, o estorno dele e o recebimento novo. O saldo fica só com o valor certo. Tudo fica no histórico da OS com quem fez, quando e por quê.</p>
            <p class="mt-2"><strong>Para evitar reabrir:</strong> ao clicar em <strong>Fechar O.S.</strong> ou <strong>Registrar pagamento</strong>, o sistema mostra uma conferência com o total, cada forma de pagamento, o que fica a receber (e quando vence) e se o carro vai ser entregue. Também avisa se faltou o km, se o responsável está "a definir" ou se a soma não bate. Confira e clique em <strong>Confirmar</strong>, ou em <strong>Voltar e corrigir</strong>.</p>
            <p class="mt-2"><strong>Km e data de entrada:</strong> cada OS guarda o km daquela visita; a OS nova abre com o km em branco e mostra embaixo o último registrado, para não repetir o da vez passada. Se o carro chegou antes de abrir a OS (ex.: entrou no sábado, OS aberta na segunda), mude o campo <strong>Carro entrou em</strong> ao abrir. Já aberta (mesmo entregue): no alto da OS, ao lado da data de <strong>Início</strong>, clique em <strong>corrigir</strong> (ou aba <strong>Entrada e inspeção</strong> → <strong>Corrigir data de entrada ou km</strong>). A correção fica no histórico.</p>
            <p class="mt-2"><strong>Garantia:</strong> toda OS sai com 6 meses (180 dias), contados da entrega. Para outro prazo, mude em <strong>Editar</strong>, no campo Garantia (dias).</p>
        </li>
        <li id="venda-balcao" class="card card-corpo">
            <h2>Venda balcão com nome do cliente</h2>
            <p class="mt-2">Na venda balcão (sem carro), o cliente não precisa ter cadastro. Na OS, no campo <strong>Cliente</strong> do quadro de cima, escreva o nome e clique em <strong>Salvar</strong>. O nome aparece na OS, na lista e na impressão. Para mudar, é só escrever outro e salvar de novo.</p>
        </li>
        <li id="cronograma" class="card card-corpo">
            <h2>Cronograma de pagamentos e recebimentos</h2>
            <p class="mt-2">Em <strong>Financeiro → Cronograma de pagamentos</strong> aparecem, dia a dia, as contas a receber e a pagar do período, com o total de cada dia e o total do período. Escolha as datas, se quer só pagamentos ou só recebimentos e a situação (em aberto, já pagas ou todas). Clique em <strong>Imprimir</strong> para tirar a folha.</p>
            <p class="mt-2"><strong>Folha de uma conta com todas as parcelas</strong> (como no Oficina Inteligente): em Contas a pagar, clique em <strong>Imprimir</strong> na linha da conta; em Contas a receber, abra a conta e clique em <strong>Imprimir</strong>. Sai a folha com os dados do documento, o pagamento e a lista de parcelas (pagas e em aberto), com os totais.</p>
        </li>
        <li id="texto-orcamento" class="card card-corpo">
            <h2>Texto que sai em todo orçamento</h2>
            <p class="mt-2">Em <strong>Empresa → Regras da oficina</strong>, o campo <strong>Texto que sai em todo orçamento</strong> guarda as observações (validade, mão de obra com peça do cliente, avaliação presencial). Ele aparece na impressão da OS enquanto ela não foi fechada e no link do orçamento que o cliente recebe.</p>
        </li>
        <li id="cobranca" class="card card-corpo">
            <h2>Cobrar o que ficou a receber</h2>
            <p class="mt-2">OS fechada com <strong>Pagamento em aberto</strong>, a prazo ou boleto vira conta em <strong>Financeiro → Contas a receber</strong>.</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li><strong>Na mão:</strong> na lista ou dentro da conta, clique em <strong>Cobrar</strong> / <strong>Cobrar pelo WhatsApp</strong>. Abre o WhatsApp com a mensagem pronta: valor, número da OS e placa, vencimento e o Pix da oficina (quando tem conta bancária com chave Pix cadastrada em Bancos). É só conferir e enviar.</li>
                <li><strong>Automático:</strong> no alto de Contas a receber, clique em <strong>Ligar cobrança automática</strong>. Com o WhatsApp automático conectado, o cliente recebe a mensagem às 9h <strong>no dia do vencimento</strong> e de novo <strong>3 dias depois</strong>, uma vez cada. Para desligar, clique em <strong>Desligar</strong> no mesmo lugar.</li>
                <li>Não são cobrados: cartão que a maquininha paga depois e desconto/garantia (o cliente já acertou), nem cliente que pediu para não receber mensagens.</li>
                <li>Quando o cliente pagar, abra a conta e clique em <strong>Receber</strong> com a forma usada: entra no caixa de hoje.</li>
            </ul>
            <p class="mt-2">Lembrete de horário: com o WhatsApp automático, quem tem horário marcado recebe às 9h do dia anterior um "Lembrando do seu horário amanhã". Se responder SIM, confirma; se pedir para remarcar, aparece em Pendências de hoje.</p>
        </li>
        <li id="mobilidade" class="card card-corpo">
            <h2>Condutores, CNH e retirada</h2>
            <ol class="mt-2 list-decimal space-y-2 pl-5">
                <li>Em <strong>Condutores e retirada</strong>, cadastre a pessoa e abra <strong>Consulta e Verificação de CNH</strong>. Fotografe ou selecione a imagem. O navegador tenta ler os dados e detectar o QR. Compare com o documento e registre validade, categoria e resultado da conferência.</li>
                <li>A leitura local auxilia a comparação dos dados. Autenticidade e situação atual do direito de dirigir aparecem separadamente. Se a oficina exigir confirmação oficial, a liberação fica bloqueada enquanto a integração estiver indisponível.</li>
                <li>Para retirada, clique em <strong>Retirada</strong> na OS, selecione o condutor e registre o aceite. Quando for um terceiro, anote a autorização do responsável. Conclua a entrega pela OS.</li>
            </ol>
        </li>
        @can('locacao.ver')
        <li id="locacao" class="card card-corpo">
            <h2>Locação: carro reserva e aluguel</h2>
            <ol class="mt-2 list-decimal space-y-2 pl-5">
                <li>Ligue o módulo em <strong>Ajustes › Empresa e módulos › Módulos</strong>. Desligado, nada de Locação aparece no sistema.</li>
                <li><strong>Boleto parcelado:</strong> em <strong>Financeiro → Contas a pagar → Lançar despesa</strong>, informe o valor total e o primeiro vencimento, escolha o número de <strong>Parcelas</strong> e clique em <strong>Dividir em parcelas</strong>. Confira a data e o valor de cada parcela (dá para mudar) e clique em <strong>Lançar</strong>. Depois, se um boleto mudar de data ou de valor, use <strong>Alterar</strong> na linha da parcela em aberto.</li>
                <li>Oficina e Locadora ficam separadas: no alto do menu, use os botões <strong>Oficina</strong> e <strong>Locadora</strong> para trocar de área. Caixa, contas a receber e contas a pagar mostram só a área em que você está.</li>
                <li>Em <strong>Locação → Reservas e frota</strong>, cadastre os carros da frota.</li>
                <li><strong>Carro reserva</strong>: para o cliente que deixou o carro na oficina. Escolha a OS (ou clique em <strong>Carro reserva</strong> dentro da OS). Pode ser carro da frota ou de locadora parceira, cobrado ou cortesia.</li>
                <li><strong>Aluguel</strong>: aluguel comum, sem OS. Escolha o cliente e um carro da frota.</li>
                <li>Registre quilometragem, combustível, vistoria e fotos na saída e na devolução. Na devolução, diárias e taxas viram um título em <strong>Contas a receber</strong>, na categoria Locação, separado da oficina no <strong>Resumo do mês</strong>. A caução é registrada à parte.</li>
                <li>Em <strong>Contratos e vistorias</strong>, o dono ou gerente edita os modelos. Gere o contrato dentro da reserva e use <strong>Imprimir / salvar PDF</strong>.</li>
            </ol>
        </li>
        @endcan

        <li id="produtos" class="card card-corpo">
            <h2>4. Cadastre produtos e controle o estoque</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Abra <strong>Estoque → Produtos → Novo produto</strong>. Em <strong>Nome</strong>, coloque o que a peça é, por exemplo, <strong>Pastilha de freio dianteira</strong>. Em <strong>Aplicação</strong>, escreva em quais carros ela serve, por exemplo, <strong>Duster 1.6, Sandero</strong> ou <strong>Todos</strong>. A busca de produtos também procura pela aplicação: digite o carro e aparecem as peças que servem nele.</li>
                <li>Em <strong>Estoque → Análise e sugestão de compra</strong> aparecem a curva ABC (as peças que mais vendem), as peças paradas e o que comprar. Marque os produtos, confira a quantidade e clique em <strong>Criar pedido de compra</strong>: sai um pedido para cada fornecedor. No pedido, use <strong>Enviar pelo WhatsApp</strong> ou <strong>Imprimir</strong>. Quando a mercadoria chegar, clique em <strong>Confirmar recebimento</strong>: escolha dar entrada pela nota (XML) ou direto pelo pedido.</li>
                <li>Em <strong>Fornecedor</strong>, escolha de quem vocês costumam comprar a peça (as entradas por nota preenchem sozinhas). Em <strong>Fabricante / marca</strong> e <strong>Categoria</strong>, comece a digitar e escolha na lista. Se não existir, digite o nome novo: ele é cadastrado ao salvar o produto. Para corrigir ou desativar, use <strong>Produtos → Categorias</strong> ou <strong>Fabricantes</strong>.</li>
                <li>Escolha a <strong>Unidade</strong>, como unidade ou litro. Deixe o <strong>Código interno</strong> em branco para o sistema gerar o próximo número sozinho. Preencha <strong>Código de barras</strong>, referência do fabricante, localização e NCM quando aplicável. Na emissão fiscal, confira o NCM com a contabilidade.</li>
                <li>Informe <strong>Custo médio</strong> pelo valor de compra e <strong>Preço de venda</strong> pelo que será cobrado. Em <strong>Quantidade em estoque agora</strong>, coloque o saldo físico inicial. Use <strong>Estoque mínimo</strong> para sinalizar a hora de repor.</li>
                <li>Clique em <strong>Cadastrar produto</strong>. Abra a ficha para conferir o saldo e as movimentações. Para entrada, perda, devolução ou inventário, use <strong>Mexer no estoque</strong> e informe o motivo. Em uma contagem, informe o total encontrado na prateleira.</li>
            </ol>
            <p class="mt-3 text-suave"><strong>Exemplo:</strong> um filtro custa R$ 25,00 e é vendido por R$ 45,00. Se há 10 filtros e você quer repor ao chegar em 3, cadastre estoque inicial 10 e mínimo 3.</p>
            <p class="mt-2 text-suave"><strong>Leitor de código de barras:</strong> toque em <strong>Escanear código</strong> na busca ou no cadastro de Produtos e fotografe a etiqueta inteira, sem reflexo. Confira o código preenchido e clique em <strong>Buscar</strong> ou salve o produto. Se usar um leitor USB ou Bluetooth que funciona como teclado, coloque o cursor no campo antes de escanear.</p>
            <p class="mt-2 text-suave">Para cadastrar vários produtos, use <strong>Importar</strong> e baixe o modelo CSV. Para dar entrada com uma nota de compra, use <strong>Entrada por XML</strong>, confira os itens e vincule os produtos existentes antes de lançar no estoque.</p>
            <p class="mt-2">Para listar peças equivalentes, coloque o mesmo <strong>Grupo de equivalência</strong> nos produtos compatíveis com a mesma unidade. A ficha do produto mostra as opções, o saldo e o preço. Para uma troca de óleo, use <strong>Modelos de OS</strong> para reunir óleo, filtro e mão de obra.</p>
            @can('estoque.ver')<a class="btn btn-sm mt-3" href="{{ route('produtos.index') }}">Abrir Produtos</a>@endcan
        </li>
        <li id="bancos" class="card card-corpo">
            <h2>5. Cadastre a conta bancária da oficina</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Abra <strong>Bancos</strong>. Em <strong>Cadastrar conta</strong>, informe o <strong>Apelido</strong>, como <strong>Conta principal</strong>, e o nome do <strong>Banco</strong>.</li>
                <li>Preencha <strong>Código do banco</strong>, <strong>Agência</strong> e <strong>Número da conta</strong> conforme os dados do banco, quando aplicáveis. Selecione <strong>Corrente</strong>, <strong>Poupança</strong> ou <strong>Pagamento</strong> em <strong>Tipo de conta</strong>.</li>
                <li>Clique em <strong>Cadastrar conta</strong> e confira a conta na lista. Para receber por Pix nessa conta, siga a configuração abaixo.</li>
            </ol>
            <p class="mt-3 text-suave">O cadastro identifica a conta no AutoConfiança. Ele serve de base para registrar movimentos, importar extratos e configurar a chave Pix.</p>
            @can('financeiro.ver')<a class="btn btn-sm mt-3" href="{{ route('bancos.index') }}">Abrir Bancos</a>@endcan
        </li>
        <li id="pix" class="card card-corpo">
            <h2>6. Configure, gere e confirme um Pix manual</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Em <strong>Bancos</strong>, abra a conta que vai receber e clique em <strong>Configurar Pix manual</strong>. Escolha o tipo de chave: CPF, CNPJ, celular, e-mail ou aleatória. Digite a chave já cadastrada no banco. Para celular, use o formato internacional, como <strong>+55</strong> seguido de DDD e número.</li>
                <li>Informe o <strong>Nome do recebedor</strong> e a <strong>Cidade</strong>. Clique em <strong>Salvar Pix manual</strong>. A conta vai aparecer como configurada.</li>
                <li>Confira se a cobrança está em <strong>Contas a receber → Em aberto</strong>. Abra <strong>Pix</strong>, selecione a <strong>Conta bancária</strong> e a <strong>Conta a receber</strong> e clique em <strong>Preparar cobrança</strong>.</li>
                <li>Na lista de cobranças, abra <strong>Ver QR Code e Pix Copia e Cola</strong>. Antes do pagamento, confira no aplicativo do banco o recebedor e o valor.</li>
                <li>Depois que o crédito aparecer no extrato da oficina, clique em <strong>Confirmar recebimento</strong>. O AutoConfiança baixa o título em <strong>Contas a receber</strong> e marca a cobrança como confirmada.</li>
            </ol>
            <p class="mt-3 text-suave">A baixa do Pix manual depende da sua conferência no banco. Se você cancelar a preparação no AutoConfiança, um QR Code já compartilhado ainda pode ser pago no banco.</p>
            @can('financeiro.ver')
                <div class="mt-3 flex flex-wrap gap-2">
                    <a class="btn btn-sm" href="{{ route('bancos.index') }}">Configurar chave</a>
                    <a class="btn btn-sm" href="{{ route('receber.index') }}">Ver contas a receber</a>
                    <a class="btn btn-sm" href="{{ route('pix.index') }}">Abrir Pix</a>
                </div>
            @endcan
        </li>
        <li id="conciliacao" class="card card-corpo">
            <h2>7. Importe e concilie o extrato</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Exporte o extrato no aplicativo do banco. Em <strong>Bancos</strong>, abra a conta correspondente, expanda <strong>Importar extrato</strong> e selecione o arquivo em <strong>Importar OFX</strong> ou <strong>Importar CSV</strong>.</li>
                <li>Se usar CSV, separe as colunas por ponto e vírgula e use o cabeçalho <code>data;descricao;valor_centavos;referencia</code>. Use data no formato <code>AAAA-MM-DD</code> e uma referência única por movimento. Por exemplo, R$ 150,00 de entrada é <code>15000</code> e R$ 25,00 de saída é <code>-2500</code>.</li>
                <li>Em <strong>Últimos movimentos</strong>, abra <strong>Conciliar</strong> no lançamento. Escolha uma sugestão ou digite o ID do título já recebido ou pago. Confira se o valor do título bate com o do extrato e clique em <strong>Conciliar</strong>.</li>
                <li>Para corrigir um vínculo, clique em <strong>Desfazer vínculo</strong>. A conciliação vincula o extrato ao título já liquidado. O pagamento ou recebimento é registrado no financeiro antes dessa etapa.</li>
            </ol>
            @can('financeiro.ver')<a class="btn btn-sm mt-3" href="{{ route('bancos.index') }}">Ver movimentos bancários</a>@endcan
        </li>
        <li id="notas-fiscais" class="card card-corpo">
            <h2>8. Configure e emita notas fiscais</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Em <strong>Empresa → Dados fiscais</strong>, confira com a contabilidade o CNPJ, a razão social, o endereço, a inscrição municipal, o código IBGE e o regime tributário. Para a primeira oficina, em <strong>Hortolândia/SP</strong>, o código IBGE é <strong>3519071</strong>. Use o código e as regras da cidade da própria oficina nos próximos cadastros.</li>
                <li>Confirme o emissor aplicável ao CNPJ. Em Hortolândia, o portal municipal é o <strong>Giss Online V2</strong> para quem emite pelo município. Para microempresas e empresas de pequeno porte do Simples Nacional, a NFS-e deve ser emitida pelo <strong>Emissor Nacional</strong> desde 1º de novembro de 2026. A integração atual do AutoConfiança usa o fluxo municipal da Focus NFe. Enquanto o fluxo aplicável à oficina não estiver homologado, emita a nota no portal correspondente.</li>
                <li>Quando o fluxo municipal for o correto, confirme o credenciamento, certificado digital e os códigos de serviço com a contabilidade e o provedor. Cadastre o token da Focus em <strong>Empresa → Dados fiscais</strong> e comece pelo ambiente <strong>Homologação</strong>. A demonstração e a homologação servem para teste.</li>
                <li>Na OS, confira o cadastro do cliente e os itens aprovados. Registre o recebimento e abra <strong>Notas fiscais</strong> na OS. Use <strong>Emitir NFS-e (serviços)</strong> para os serviços. Para peças, use NFC-e ou NF-e conforme a orientação fiscal da oficina e confira o NCM dos produtos.</li>
                <li>Confira o retorno em <strong>Notas fiscais</strong>. Se estiver processando, use <strong>Atualizar situação</strong>. Se houver rejeição, revise a mensagem antes de tentar novamente. Quando disponível, consulte o PDF ou XML da nota autorizada.</li>
            </ol>
            <div class="mt-3 flex flex-wrap gap-2">
                @can('empresa.configurar')<a class="btn btn-sm" href="{{ route('empresa.edit') }}">Abrir dados da empresa</a>@endcan
                @can('notas.emitir')<a class="btn btn-sm" href="{{ route('notas.index') }}">Abrir Notas fiscais</a>@endcan
                <a class="btn btn-sm" href="https://www.hortolandia.sp.gov.br/nfse/" target="_blank" rel="noopener">NFS-e de Hortolândia</a>
                <a class="btn btn-sm" href="https://www.gov.br/nfse/pt-br" target="_blank" rel="noopener">Portal Nacional da NFS-e</a>
            </div>
        </li>
        <li id="historico-antigo" class="card card-corpo">
            <h2>Histórico do sistema antigo</h2>
            <p class="mt-2">Clientes, veículos, produtos, fornecedores e contas vieram do sistema anterior. As OS antigas aparecem na ficha do <strong>veículo</strong>, em <strong>Serviços no sistema anterior</strong>, só para consulta: não dá para editar nem faturar por ali. O saldo de estoque não foi trazido: confira na prateleira e acerte em <strong>Mexer no estoque</strong>.</p>
            @can('veiculos.ver')<a class="btn btn-sm mt-3" href="{{ route('veiculos.index') }}">Abrir Veículos</a>@endcan
        </li>
        <li id="instalar-app" class="card card-corpo">
            <h2>9. Instale o sistema no celular</h2>
            <p class="mt-2">No Android, abra o AutoConfiança pelo Chrome e use <strong>Instalar app</strong> ou <strong>Adicionar à tela inicial</strong>. No iPhone, abra pelo Safari e use <strong>Compartilhar → Adicionar à Tela de Início</strong>.</p>
            <p class="mt-2">Depois, abra pelo ícone do AutoConfiança e entre com a conta da oficina. Mantenha a internet ativa para buscar dados e salvar o atendimento.</p>
            <a class="btn btn-sm mt-3" href="{{ route('instalar') }}">Abrir instruções de instalação</a>
        </li>
        <li id="email" class="card card-corpo">
            <h2>E-mail da oficina</h2>
            <p class="mt-2">O e-mail <strong>contato@confiancarev.com.br</strong> é aberto pelo botão <strong>E-mail da oficina</strong>, no fim do menu, embaixo do seu nome. Ele abre em outra aba e tem login próprio (e-mail e senha da caixa), diferente do login do sistema.</p>
        </li>
        <li id="caixa" class="card card-corpo">
            <h2>10. Abra, confira e feche o caixa</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Em <strong>Caixa</strong>, informe o <strong>Troco inicial</strong> e clique em <strong>Abrir caixa</strong>. Para registrar um recebimento em dinheiro, o caixa precisa estar aberto.</li>
                <li>Durante o dia, confira <strong>Movimentações deste caixa</strong> e os totais por forma de pagamento. Em <strong>Reforço ou retirada</strong>, use <strong>Colocar troco</strong> ou <strong>Retirar dinheiro</strong>, com valor e motivo.</li>
                <li>No fim do turno, conte o dinheiro físico da gaveta. Informe o <strong>Dinheiro contado</strong>, registre uma observação se houver diferença e clique em <strong>Fechar caixa</strong>. O histórico mostra o esperado, o contado e a diferença.</li>
            </ol>
            <p class="mt-2">Em <strong>Relatórios</strong> (no menu Dinheiro) tem o <strong>Fechamento diário</strong>, a <strong>Listagem de OS</strong>, as <strong>OS por pagamento</strong> e as <strong>Vendas por grupo e marca</strong>. Escolha o período e clique em <strong>Imprimir</strong> (na janela de impressão dá para salvar em PDF) ou em <strong>Baixar Excel</strong>.</p>
            <p class="mt-2">Em <strong>Resultado (DRE)</strong> está o lucro mês a mês: receita de serviços e peças, custo das peças vendidas, comissões e despesas por categoria, com o ponto de equilíbrio. Troque a visão para <strong>Caixa</strong> para ver o que entrou e saiu de verdade. Em <strong>Fluxo de caixa</strong>, informe o saldo de hoje e veja o que vai entrar e sair nos próximos dias e qual dia fica mais apertado.</p>
            <p class="mt-2"><strong>Comissões:</strong> em <strong>Usuários</strong>, cada pessoa pode ter % sobre serviços, % sobre peças (como mecânico) e % de consultor (sobre o total das OS que atendeu). O consultor é escolhido na OS, no campo <strong>Consultor (quem atendeu)</strong>. A comissão é calculada na entrega.</p>
            <p class="mt-2"><strong>Pós-venda:</strong> alguns dias depois da entrega (o número de dias fica em Empresa e módulos), o sistema pergunta ao cliente como ficou o carro. Com o WhatsApp automático, sai sozinho às 9h. Sem ele, abra <strong>Atendimento → Pós-venda</strong>, clique em <strong>Abrir WhatsApp</strong> e depois em <strong>Já enviei</strong>.</p>
            <p class="mt-2"><strong>Pedir avaliação no Google:</strong> em <strong>Empresa e módulos</strong>, preencha <strong>Link para avaliar no Google</strong>. A mensagem do pós-venda passa a terminar com um convite para o cliente avaliar a oficina, com o link. Em branco, não pede.</p>
            @can('caixa.operar')<a class="btn btn-sm mt-3" href="{{ route('caixa.index') }}">Abrir Caixa</a>@endcan
        </li>
        <li id="acesso-suporte" class="card card-corpo">
            <h2>11. Ajuda com o acesso</h2>
            <p class="mt-2">Se alguém da equipe esquecer a senha, o responsável pode definir uma nova em <strong>Usuários → Editar</strong>. Se quem perdeu o acesso foi o próprio responsável e o e-mail de recuperação não chegar, fale com o suporte do sistema (SoftMax).</p>
            @can('empresa.configurar')<p class="mt-2">A mensalidade do sistema aparece para o responsável em <strong>Ajustes → Mensalidade do sistema</strong>, com o Pix (QR Code e copia e cola) e o botão <strong>Já paguei</strong>. Perto do vencimento, um aviso aparece no alto das telas.</p>@endcan
        </li>
    </ol>
</x-app>
