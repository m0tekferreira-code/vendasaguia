<!DOCTYPE html>
<html lang="pt-br" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vendas Águia — Assistente de Vendas com IA</title>
    <link rel="icon" type="image/svg+xml" href="icon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['-apple-system', 'BlinkMacSystemFont', '"Segoe UI"', 'Roboto', 'Helvetica', 'Arial', 'sans-serif'],
                    },
                    colors: {
                        'brand':       '#f59e0b',
                        'brand-dark':  '#d97706',
                        'brand-deep':  '#0f172a',
                        'apple-blue':  '#0071e3',
                        'apple-dark':  '#1d1d1f',
                        'apple-gray':  '#86868b',
                        'apple-bg':    '#fbfbfd',
                    },
                    boxShadow: {
                        'apple':       '0 4px 24px rgba(0,0,0,0.04)',
                        'apple-hover': '0 10px 40px rgba(0,0,0,0.08)',
                    }
                }
            }
        }
    </script>
    <style>
        .fade-in-section {
            opacity: 0;
            transform: translateY(20px);
            transition: opacity 1s ease-out, transform 1s ease-out;
            will-change: opacity, visibility;
        }
        .fade-in-section.is-visible { opacity: 1; transform: none; }

        .glass-nav {
            background-color: rgba(251, 251, 253, 0.85);
            backdrop-filter: saturate(180%) blur(20px);
            -webkit-backdrop-filter: saturate(180%) blur(20px);
        }
        details > summary { list-style: none; }
        details > summary::-webkit-details-marker { display: none; }
    </style>
</head>
<body class="bg-apple-bg text-apple-dark font-sans antialiased overflow-x-hidden">

    <!-- Navigation -->
    <nav class="fixed top-0 w-full z-50 glass-nav border-b border-gray-200/50 transition-all duration-300">
        <div class="max-w-5xl mx-auto px-6 h-14 flex justify-between items-center text-sm">

            <!-- Logo: ícone SVG inline + nome -->
            <a href="#" class="flex items-center gap-2.5">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" class="w-8 h-8 shrink-0">
                    <rect width="200" height="200" rx="40" fill="#0f172a"/>
                    <path d="M 100,88 C 72,74 42,60 8,60 L 8,76 C 42,76 72,90 100,100 Z" fill="#f59e0b"/>
                    <path d="M 100,100 C 72,90 42,84 8,94 L 8,76 C 42,76 72,90 100,100 Z" fill="#d97706"/>
                    <path d="M 100,88 C 128,74 158,60 192,60 L 192,76 C 158,76 128,90 100,100 Z" fill="#f59e0b"/>
                    <path d="M 100,100 C 128,90 158,84 192,94 L 192,76 C 158,76 128,90 100,100 Z" fill="#d97706"/>
                    <path d="M 92,96 C 89,118 88,138 100,158 C 112,138 111,118 108,96 Z" fill="#f59e0b"/>
                    <path d="M 96,155 C 94,164 96,173 100,176 C 104,173 106,164 104,155 Z" fill="#f59e0b"/>
                    <path d="M 92,153 C 88,162 88,172 93,174 L 94,163 Z" fill="#d97706"/>
                    <path d="M 108,153 C 112,162 112,172 107,174 L 106,163 Z" fill="#d97706"/>
                    <ellipse cx="100" cy="66" rx="20" ry="24" fill="#f59e0b"/>
                    <path d="M 116,59 C 130,57 136,65 131,73 C 127,70 120,67 116,59 Z" fill="#d97706"/>
                    <path d="M 116,65 L 129,69 L 121,78 L 115,72 Z" fill="#d97706"/>
                    <circle cx="110" cy="60" r="6" fill="#0f172a"/>
                    <circle cx="111.8" cy="58.5" r="2" fill="white"/>
                    <path d="M 90,46 L 86,34 L 93,44 Z" fill="#f59e0b"/>
                    <path d="M 100,44 L 100,31 L 103,44 Z" fill="#f59e0b"/>
                    <path d="M 110,46 L 114,34 L 107,44 Z" fill="#f59e0b"/>
                </svg>
                <span class="font-bold text-base tracking-tight text-apple-dark">Vendas <span class="text-brand">Águia</span></span>
            </a>

            <div class="hidden md:flex space-x-8 text-apple-dark/80 font-medium">
                <a href="#overview" class="hover:text-brand transition-colors">Visão Geral</a>
                <a href="#features" class="hover:text-brand transition-colors">Recursos</a>
                <a href="#faq" class="hover:text-brand transition-colors">Perguntas</a>
            </div>

            <a href="https://wa.me/556281939718" target="_blank"
               class="bg-brand-deep text-white px-4 py-1.5 rounded-full text-xs font-medium hover:bg-black transition-transform transform hover:scale-105">
                Falar Agora
            </a>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="overview" class="relative min-h-screen flex flex-col justify-center items-center text-center px-4 pt-20 pb-10">
        <div class="max-w-4xl mx-auto fade-in-section">

            <!-- Eagle icon (grande, no hero) -->
            <div class="flex justify-center mb-8">
                <div class="w-20 h-20 rounded-3xl shadow-2xl overflow-hidden">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" class="w-full h-full">
                        <rect width="200" height="200" rx="40" fill="#0f172a"/>
                        <path d="M 100,88 C 72,74 42,60 8,60 L 8,76 C 42,76 72,90 100,100 Z" fill="#f59e0b"/>
                        <path d="M 100,100 C 72,90 42,84 8,94 L 8,76 C 42,76 72,90 100,100 Z" fill="#d97706"/>
                        <path d="M 100,88 C 128,74 158,60 192,60 L 192,76 C 158,76 128,90 100,100 Z" fill="#f59e0b"/>
                        <path d="M 100,100 C 128,90 158,84 192,94 L 192,76 C 158,76 128,90 100,100 Z" fill="#d97706"/>
                        <path d="M 92,96 C 89,118 88,138 100,158 C 112,138 111,118 108,96 Z" fill="#f59e0b"/>
                        <path d="M 96,155 C 94,164 96,173 100,176 C 104,173 106,164 104,155 Z" fill="#f59e0b"/>
                        <path d="M 92,153 C 88,162 88,172 93,174 L 94,163 Z" fill="#d97706"/>
                        <path d="M 108,153 C 112,162 112,172 107,174 L 106,163 Z" fill="#d97706"/>
                        <ellipse cx="100" cy="66" rx="20" ry="24" fill="#f59e0b"/>
                        <path d="M 116,59 C 130,57 136,65 131,73 C 127,70 120,67 116,59 Z" fill="#d97706"/>
                        <path d="M 116,65 L 129,69 L 121,78 L 115,72 Z" fill="#d97706"/>
                        <circle cx="110" cy="60" r="6" fill="#0f172a"/>
                        <circle cx="111.8" cy="58.5" r="2" fill="white"/>
                        <path d="M 90,46 L 86,34 L 93,44 Z" fill="#f59e0b"/>
                        <path d="M 100,44 L 100,31 L 103,44 Z" fill="#f59e0b"/>
                        <path d="M 110,46 L 114,34 L 107,44 Z" fill="#f59e0b"/>
                    </svg>
                </div>
            </div>

            <p class="text-sm font-semibold text-brand uppercase tracking-widest mb-3">Vendas Águia</p>
            <h1 class="text-5xl md:text-7xl lg:text-8xl font-bold tracking-tighter leading-tight mb-6 bg-clip-text text-transparent bg-gradient-to-br from-gray-900 to-gray-500">
                Venda mais.<br>Trabalhe menos.
            </h1>
            <p class="text-xl md:text-2xl text-apple-gray max-w-2xl mx-auto mb-10 leading-relaxed font-light">
                O assistente de vendas B2B no WhatsApp que conecta o ERP SuasVendas aos seus clientes e transforma conversas em pedidos reais — automaticamente.
            </p>

            <div class="flex flex-col sm:flex-row gap-4 justify-center items-center">
                <a href="https://wa.me/556281939718" target="_blank"
                   class="bg-brand text-white px-8 py-4 rounded-full text-lg hover:bg-brand-dark transition-all duration-300 shadow-lg shadow-brand/30 transform hover:-translate-y-1 font-semibold">
                    Falar com o Assistente
                </a>
                <a href="#features" class="text-brand hover:underline text-lg px-6 py-4 font-medium">
                    Saiba mais →
                </a>
            </div>
        </div>

        <div class="absolute bottom-10 animate-bounce text-apple-gray opacity-40">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"/>
            </svg>
        </div>
    </section>

    <!-- Features Bento Grid -->
    <section id="features" class="py-24 bg-white">
        <div class="max-w-5xl mx-auto px-6">
            <div class="text-center mb-20 fade-in-section">
                <h2 class="text-4xl md:text-5xl font-bold mb-4 tracking-tight">Poderosa. Simples. Automática.</h2>
                <p class="text-xl text-apple-gray">Projetada para vender enquanto você descansa.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <!-- Card 1 -->
                <div class="bg-apple-bg p-10 rounded-3xl shadow-apple hover:shadow-apple-hover transition-all duration-300 transform hover:-translate-y-1 flex flex-col justify-between h-[400px] fade-in-section">
                    <div>
                        <span class="text-xs font-bold text-apple-gray uppercase tracking-widest mb-2 block">Cérebro</span>
                        <h3 class="text-3xl font-semibold mb-4 text-transparent bg-clip-text bg-gradient-to-r from-purple-600 to-blue-500">Intelligence</h3>
                        <p class="text-apple-dark/80 text-lg leading-relaxed">
                            Powered by <strong>Gemini</strong>. Entende contexto, especificações técnicas e sabe diferenciar cimento CPII de CPIII.
                        </p>
                    </div>
                    <div class="mt-8 flex justify-end">
                        <div class="w-16 h-16 bg-gradient-to-tr from-purple-500 to-blue-500 rounded-2xl flex items-center justify-center text-white font-bold text-2xl shadow-lg">G</div>
                    </div>
                </div>

                <!-- Card 2 -->
                <div class="bg-apple-bg p-10 rounded-3xl shadow-apple hover:shadow-apple-hover transition-all duration-300 transform hover:-translate-y-1 flex flex-col justify-between h-[400px] fade-in-section" style="transition-delay: 100ms;">
                    <div>
                        <span class="text-xs font-bold text-apple-gray uppercase tracking-widest mb-2 block">Performance</span>
                        <h3 class="text-3xl font-semibold mb-4 text-apple-blue">Sales Sync</h3>
                        <p class="text-apple-dark/80 text-lg leading-relaxed">
                            Integração nativa com <strong>SuasVendas</strong>. Consulta estoque real, preços de tabela e lança o pedido oficial.
                        </p>
                    </div>
                    <div class="mt-8 flex justify-end">
                        <div class="w-16 h-16 bg-apple-blue rounded-2xl flex items-center justify-center text-white font-bold text-2xl shadow-lg">S</div>
                    </div>
                </div>

                <!-- Card 3 -->
                <div class="bg-apple-bg p-10 rounded-3xl shadow-apple hover:shadow-apple-hover transition-all duration-300 transform hover:-translate-y-1 flex flex-col justify-between h-[400px] fade-in-section" style="transition-delay: 200ms;">
                    <div>
                        <span class="text-xs font-bold text-apple-gray uppercase tracking-widest mb-2 block">Disponibilidade</span>
                        <h3 class="text-3xl font-semibold mb-4 text-green-600">Always On</h3>
                        <p class="text-apple-dark/80 text-lg leading-relaxed">
                            24h por dia, 7 dias por semana. Atende dezenas de clientes ao mesmo tempo, sem parar.
                        </p>
                    </div>
                    <div class="mt-8 flex justify-end">
                        <div class="w-16 h-16 bg-green-500 rounded-2xl flex items-center justify-center text-white font-bold text-2xl shadow-lg">24h</div>
                    </div>
                </div>
            </div>

            <!-- Big Integration Feature -->
            <div class="mt-8 bg-brand-deep rounded-3xl p-10 md:p-20 text-center text-white shadow-2xl fade-in-section overflow-hidden relative">
                <div class="relative z-10 transition-transform duration-700 hover:scale-105">
                    <h3 class="text-3xl md:text-5xl font-bold mb-6">Integração Total.</h3>
                    <p class="text-xl md:text-2xl text-gray-400 max-w-3xl mx-auto mb-10">
                        Do "Bom dia" ao "Pedido Confirmado". O Vendas Águia percorre todo o fluxo acessando seu banco MySQL e sincronizando dados na nuvem em milissegundos.
                    </p>
                    <div class="flex flex-wrap justify-center gap-4 text-sm font-medium">
                        <span class="bg-white/10 px-6 py-2 rounded-full backdrop-blur-sm border border-white/10">MySQL</span>
                        <span class="bg-white/10 px-6 py-2 rounded-full backdrop-blur-sm border border-white/10">Evolution API</span>
                        <span class="bg-white/10 px-6 py-2 rounded-full backdrop-blur-sm border border-white/10">PHP 8.2</span>
                        <span class="bg-white/10 px-6 py-2 rounded-full backdrop-blur-sm border border-white/10">Google Gemini</span>
                    </div>
                </div>
                <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[500px] h-[500px] bg-brand/15 rounded-full blur-[100px] pointer-events-none"></div>
            </div>
        </div>
    </section>

    <!-- FAQ Section -->
    <section id="faq" class="py-24 bg-apple-bg border-t border-gray-200">
        <div class="max-w-3xl mx-auto px-6 divide-y divide-gray-200">
            <h2 class="text-3xl md:text-4xl font-bold mb-12 text-center fade-in-section">Perguntas Frequentes</h2>

            <details class="group py-6 cursor-pointer fade-in-section">
                <summary class="flex justify-between items-center font-medium text-xl list-none text-apple-dark group-hover:text-brand transition-colors">
                    <span>O assistente é humano?</span>
                    <span class="transition duration-300 group-open:rotate-45 text-2xl font-light text-apple-gray">+</span>
                </summary>
                <div class="text-apple-gray mt-4 leading-relaxed text-lg">
                    Não. O Vendas Águia é uma Inteligência Artificial avançada, mas foi treinado para conversar de forma natural, cordial e profissional — simulando a melhor vendedora da sua equipe.
                </div>
            </details>

            <details class="group py-6 cursor-pointer fade-in-section">
                <summary class="flex justify-between items-center font-medium text-xl list-none text-apple-dark group-hover:text-brand transition-colors">
                    <span>Ele realmente cria o pedido no ERP?</span>
                    <span class="transition duration-300 group-open:rotate-45 text-2xl font-light text-apple-gray">+</span>
                </summary>
                <div class="text-apple-gray mt-4 leading-relaxed text-lg">
                    Sim. Diferente de chatbots comuns, o Vendas Águia usa <strong>Function Calling</strong>: quando o cliente confirma a compra, o agente executa a gravação diretamente no banco e sincroniza com o SuasVendas.
                </div>
            </details>

            <details class="group py-6 cursor-pointer fade-in-section">
                <summary class="flex justify-between items-center font-medium text-xl list-none text-apple-dark group-hover:text-brand transition-colors">
                    <span>E se ele não souber a resposta?</span>
                    <span class="transition duration-300 group-open:rotate-45 text-2xl font-light text-apple-gray">+</span>
                </summary>
                <div class="text-apple-gray mt-4 leading-relaxed text-lg">
                    O agente é instruído a ser honesto. Se não encontrar um produto ou informação, informa o cliente de forma educada e pode registrar a solicitação para um atendente humano.
                </div>
            </details>

            <details class="group py-6 cursor-pointer fade-in-section">
                <summary class="flex justify-between items-center font-medium text-xl list-none text-apple-dark group-hover:text-brand transition-colors">
                    <span>Posso ver o painel de configurações?</span>
                    <span class="transition duration-300 group-open:rotate-45 text-2xl font-light text-apple-gray">+</span>
                </summary>
                <div class="text-apple-gray mt-4 leading-relaxed text-lg">
                    Sim, mas é uma área restrita. Acesse <code class="bg-gray-100 px-2 py-0.5 rounded text-sm">admin/config.php</code> com sua senha de administrador.
                </div>
            </details>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-gray-50 py-12 border-t border-gray-200 text-xs text-apple-gray">
        <div class="max-w-5xl mx-auto px-6 flex flex-col md:flex-row justify-between items-center gap-4">
            <div class="flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" class="w-5 h-5 rounded-md">
                    <rect width="200" height="200" rx="40" fill="#0f172a"/>
                    <path d="M 100,88 C 72,74 42,60 8,60 L 8,76 C 42,76 72,90 100,100 Z" fill="#f59e0b"/>
                    <path d="M 100,88 C 128,74 158,60 192,60 L 192,76 C 158,76 128,90 100,100 Z" fill="#f59e0b"/>
                    <path d="M 92,96 C 89,118 88,138 100,158 C 112,138 111,118 108,96 Z" fill="#f59e0b"/>
                    <ellipse cx="100" cy="66" rx="20" ry="24" fill="#f59e0b"/>
                </svg>
                <span>Copyright © 2026 Águia Vendas &amp; Tecnologia.</span>
            </div>
            <div class="flex space-x-6">
                <a href="#" class="hover:underline">Privacidade</a>
                <a href="#" class="hover:underline">Termos de Uso</a>
                <a href="#" class="hover:underline">Suporte</a>
            </div>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, { root: null, rootMargin: '0px', threshold: 0.1 });

            document.querySelectorAll('.fade-in-section').forEach(el => observer.observe(el));
        });
    </script>
</body>
</html>
