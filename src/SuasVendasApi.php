<?php

/**
 * Wrapper para a API SuasVendas v2
 * Documentação: https://documenter.getpostman.com/view/8635750/SzS8tknq?version=latest#documentacao-api-suasvendas
 */
class SuasVendasApi
{
    private $token;
    private $clienteHeader;
    private $baseUrl = 'https://api.suasvendas.com/v2/';

    public function __construct($token, $clienteHeader = null)
    {
        $this->token = $token;
        $this->clienteHeader = $clienteHeader;
    }

    /**
     * Realiza uma requisição para a API
     *
     * @param string $endpoint O endpoint (ex: 'cliente', 'produto')
     * @param string $method O método HTTP (GET, POST, PUT, DELETE)
     * @param array $data Os dados para enviar no corpo da requisição (para POST/PUT) ou query params (para GET)
     * @return mixed A resposta decodificada do JSON ou erro
     */
    public function request($endpoint, $method = 'GET', $data = [])
    {
        // Remove a barra inicial se houver, para evitar urls duplas //
        $endpoint = ltrim($endpoint, '/');
        $url = $this->baseUrl . $endpoint;

        $headers = [
            'Content-Type: application/json',
            'Token: ' . $this->token
        ];
        
        if ($this->clienteHeader) {
            $headers[] = 'Cliente: ' . $this->clienteHeader;
        }

        $ch = curl_init();

        if ($method === 'GET' && !empty($data)) {
            $url .= '?' . http_build_query($data);
        }

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        // Verifica se a constante de configuração SSL existe, se não usa false como fallback (local)
        if (defined('SSL_VERIFY')) {
             curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, SSL_VERIFY);
        } else {
             curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }

        if (($method === 'POST' || $method === 'PUT') && !empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        if ($error) {
            return ['error' => true, 'message' => $error];
        }

        $decodedResponse = json_decode($response, true);

        if ($httpCode >= 400) {
            return [
                'error' => true, 
                'http_code' => $httpCode, 
                'response' => $decodedResponse,
                'raw_body' => $response // Debug: ver o corpo bruto
            ];
        }

        return $decodedResponse;
    }

    // --- Métodos de Recurso (Wrappers) ---

    // Clientes
    public function getClientes($params = []) { return $this->request('Cliente', 'GET', $params); }
    public function getCliente($id) { return $this->request("Cliente/{$id}", 'GET'); }
    public function createCliente($data) { return $this->request('Cliente', 'POST', $data); }
    public function updateCliente($id, $data) { return $this->request("Cliente/{$id}", 'PUT', $data); }
    public function deleteCliente($id) { return $this->request("Cliente/{$id}", 'DELETE'); }

    // Contatos
    public function getContatos($params = []) { return $this->request('Contato', 'GET', $params); }
    public function getContato($id) { return $this->request("Contato/{$id}", 'GET'); }
    public function createContato($data) { return $this->request('Contato', 'POST', $data); }
    public function updateContato($id, $data) { return $this->request("Contato/{$id}", 'PUT', $data); }
    public function deleteContato($id) { return $this->request("Contato/{$id}", 'DELETE'); }

    // Vitrine - Itens
    public function getVitrineItens($params = []) { return $this->request('VitrineItem', 'GET', $params); }

    // Indústrias / Fabricantes
    public function getIndustrias($params = []) { return $this->request('Industria', 'GET', $params); }
    public function getIndustria($id) { return $this->request("Industria/{$id}", 'GET'); }

    // Tabela de Preço
    public function getTabelasPreco($params = []) { return $this->request('TabelaPreco', 'GET', $params); }

    // Produtos
    public function getProdutos($params = []) { return $this->request('Produto', 'GET', $params); }
    public function getProduto($id) { return $this->request("Produto/{$id}", 'GET'); }
    public function createProduto($data) { return $this->request('Produto', 'POST', $data); }
    public function updateProduto($id, $data) { return $this->request("Produto/{$id}", 'PUT', $data); }
    
    // Pedidos
    public function getPedidos($params = []) { return $this->request('Pedido', 'GET', $params); }
    public function getPedido($id) { return $this->request("Pedido/{$id}", 'GET'); }
    public function createPedido($data) { return $this->request('Pedido', 'POST', $data); }
    public function updatePedido($id, $data) { return $this->request("Pedido/{$id}", 'PUT', $data); }
    public function deletePedido($id) { return $this->request("Pedido/{$id}", 'DELETE'); }
    
    // Itens do Pedido
    public function getPedidoItens($params = []) { return $this->request('PedidoItem', 'GET', $params); }
    public function getPedidoItem($id) { return $this->request("PedidoItem/{$id}", 'GET'); }
    public function createPedidoItem($data) { return $this->request('PedidoItem', 'POST', $data); }
    public function updatePedidoItem($id, $data) { return $this->request("PedidoItem/{$id}", 'PUT', $data); }
    public function deletePedidoItem($id) { return $this->request("PedidoItem/{$id}", 'DELETE'); }

    // Parcelas de Recebimento (PedidoParcela)
    public function getPedidoParcelas($params = []) { return $this->request('PedidoParcela', 'GET', $params); }
    public function getPedidoParcela($id) { return $this->request("PedidoParcela/{$id}", 'GET'); }
    public function createPedidoParcela($data) { return $this->request('PedidoParcela', 'POST', $data); }
    public function updatePedidoParcela($id, $data) { return $this->request("PedidoParcela/{$id}", 'PUT', $data); }
    public function deletePedidoParcela($id) { return $this->request("PedidoParcela/{$id}", 'DELETE'); }

    // Parcelas de Recebimento (Legado/Visualização?)
    public function getParcelas($params = []) { return $this->request('ParcelasRecebimento', 'GET', $params); }

    // Transportadoras
    public function getTransportadoras($params = []) { return $this->request('Transportadora', 'GET', $params); }

    // Vendedores
    public function getVendedores($params = []) { return $this->request('Vendedor', 'GET', $params); }

    // Usuários
    public function getUsuarios($params = []) { return $this->request('Usuario', 'GET', $params); }

    // Substituição Tributária (ST)
    public function getSubstituicaoTributaria($params = []) { return $this->request('SubstituicaoTributaria', 'GET', $params); }

    // Status do Pedido
    public function getStatusPedidos($params = []) { return $this->request('StatusPedido', 'GET', $params); }

    // Regiões
    public function getRegioes($params = []) { return $this->request('Regiao', 'GET', $params); }

    // Grades de Tamanho
    public function getGradesTamanho($params = []) { return $this->request('GradeTamanho', 'GET', $params); }
}
