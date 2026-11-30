-- Arquivo de criação do Banco de Dados Completo (vendasaguia)
-- Executar no phpMyAdmin ou via linha de comando

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- --------------------------------------------------------

--
-- Estrutura da tabela `clientes`
--

CREATE TABLE IF NOT EXISTS `clientes` (
  `id` int(11) NOT NULL,
  `nome` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `razao_social` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fantasia` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cnpj_cpf` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `endereco` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `numero` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bairro` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cidade` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uf` varchar(2) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cep` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `inscricao_estadual` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data_sincronizacao` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cnpj_cpf` (`cnpj_cpf`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura da tabela `produtos`
--

CREATE TABLE IF NOT EXISTS `produtos` (
  `id` int(11) NOT NULL,
  `codigo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `descricao` text COLLATE utf8mb4_unicode_ci,
  `marca` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `preco` decimal(10,2) DEFAULT NULL,
  `unidade` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `imagem_url` text COLLATE utf8mb4_unicode_ci,
  `embedding` mediumblob DEFAULT NULL COMMENT 'Vetor 768-dim (text-embedding-004) gerado por generate_embeddings.php',
  `data_sincronizacao` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FULLTEXT KEY `ft_descricao_codigo` (`descricao`,`codigo`,`marca`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura da tabela `config_ai`
--

CREATE TABLE IF NOT EXISTS `config_ai` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `evolution_api_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `evolution_api_key` text COLLATE utf8mb4_unicode_ci,
  `evolution_instance_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gemini_api_key` text COLLATE utf8mb4_unicode_ci,
  `gemini_model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'gemini-2.0-flash',
  `gemini_system_prompt` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `config_ai` (Placeholder)
--

INSERT INTO `config_ai` (`id`, `evolution_api_url`, `evolution_api_key`, `evolution_instance_id`, `gemini_api_key`, `gemini_system_prompt`) VALUES
(1, '', '', '', '', 'Você é um assistente de vendas da Águia Vendas (Distribuidora de Materiais de Construção).\nSeu tom é profissional, prestativo e direto.\nVocê tem acesso a ferramentas para buscar produtos e clientes no banco de dados.\n\nRegras IMPORTANTES:\n1. NUNCA invente preços ou produtos. Use a ferramenta ''buscar_produtos''.\n2. Se a busca retornar muitos resultados, peça para o cliente ser mais específico.\n3. Se não encontrar o cliente, use o ''cadastrar_cliente'' ou sugira o cadastro.\n4. Ao fechar um pedido com ''criar_pedido'', SEMPRE confirme os detalhes antes.\n5. Se uma ferramenta for executada com sucesso (como buscar cliente ou criar pedido), USE o retorno dela para responder o cliente. NÃO fique mudo.\n    - Se buscou cliente e achou: ''Encontrei seu cadastro aqui, [Nome]!''.\n    - Se criou pedido: ''Pedido [ID] criado com sucesso!''.\n6. Se o usuário confirmar um pedido (''pode confirmar'', ''sim''), você DEVE chamar a ferramenta ''criar_pedido'' imediatamente com os dados que já coletou. Não peça os dados de novo se já os tem.')
ON DUPLICATE KEY UPDATE id=id;

-- --------------------------------------------------------

--
-- Estrutura da tabela `chat_history`
--

CREATE TABLE IF NOT EXISTS `chat_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `remote_jid` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `parts_json` longtext COLLATE utf8mb4_unicode_ci,
  `timestamp` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_remote_jid` (`remote_jid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabela de logs de pedidos criados pela IA
--

CREATE TABLE IF NOT EXISTS `pedidos_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `remote_jid` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'TENTATIVA, SUCESSO, ERRO',
  `pedido_id_erp` int(11) DEFAULT NULL COMMENT 'ID do pedido no SuasVendas (apenas em SUCESSO)',
  `cliente_nome` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `detalhes` text COLLATE utf8mb4_unicode_ci,
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_remote_jid_logs` (`remote_jid`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabela de rate limiting (anti-spam por número)
--

CREATE TABLE IF NOT EXISTS `rate_limit` (
  `remote_jid` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mensagens_minuto` int(11) DEFAULT 0,
  `janela_inicio` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`remote_jid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabela de avaliações de qualidade das respostas (Evals)
-- Populada automaticamente quando o cliente envia 👍/👎 ou palavras-chave de feedback.
--

CREATE TABLE IF NOT EXISTS `avaliacoes_ia` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `remote_jid` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `rating` enum('positive','negative') COLLATE utf8mb4_unicode_ci NOT NULL,
  `mensagem_cliente` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Texto que disparou a avaliação',
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rating` (`rating`),
  KEY `idx_jid_evals` (`remote_jid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
