<?php require_once __DIR__ . '/../auth.php'; ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emissão de Pedidos - SuasVendas</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .product-card { cursor: pointer; transition: 0.3s; }
        .product-card:hover { background-color: #f8f9fa; transform: translateY(-2px); }
        .cart-section { background-color: #f0f2f5; border-radius: 10px; padding: 20px; }
        .spinner-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.8); z-index: 9999; display: flex; align-items: center; justify-content: center; visibility: hidden; }
    </style>
</head>
<body class="bg-light">

    <!-- Loading Spinner -->
    <div id="loading" class="spinner-overlay">
        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
            <span class="visually-hidden">Carregando...</span>
        </div>
    </div>

    <div class="container py-4">
        <h2 class="mb-4 text-primary fw-bold">Novo Pedido</h2>

        <div class="row g-4">
            <!-- Left Column: Selection -->
            <div class="col-md-8">
                
                <!-- 1. Cliente -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold">
                        1. Selecionar Cliente
                    </div>
                    <div class="card-body">
                        <div class="input-group mb-2">
                            <input type="text" id="clientSearch" class="form-control" placeholder="Digite o Nome, CPF ou CNPJ...">
                            <button class="btn btn-outline-primary" type="button" onclick="searchClients()">Buscar</button>
                        </div>
                        <select id="clientSelect" class="form-select size-5" size="5" style="display:none;">
                            <!-- Options populated via JS -->
                        </select>
                        <div id="selectedClientBadge" class="mt-2" style="display:none;">
                            Cliente Selecionado: <span class="badge bg-success fs-6" id="clientNameDisplay"></span>
                        </div>
                    </div>
                </div>

                <!-- 2. Produtos -->
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold">
                        2. Adicionar Produtos
                    </div>
                    <div class="card-body">
                        <div class="input-group mb-3">
                            <input type="text" id="productSearch" class="form-control" placeholder="Buscar produto por nome ou código...">
                            <button class="btn btn-primary" type="button" onclick="searchProducts()">Pesquisar</button>
                        </div>
                        
                        <div id="productsResults" class="list-group" style="max-height: 400px; overflow-y: auto;">
                            <!-- Products populated via JS -->
                            <div class="text-center text-muted py-4">Realize uma busca para ver os produtos.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Cart -->
            <div class="col-md-4">
                <div class="card shadow-sm sticky-top" style="top: 20px;">
                    <div class="card-header bg-primary text-white fw-bold d-flex justify-content-between align-items-center">
                        <span>Carrinho</span>
                        <span class="badge bg-light text-primary" id="cartCount">0</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                            <table class="table table-sm table-striped mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Item</th>
                                        <th style="width: 60px;">Qtd</th>
                                        <th class="text-end pe-3">Subtotal</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="cartTableBody">
                                    <!-- Cart items -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer bg-white border-top">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="fw-bold">Total:</span>
                            <span class="fs-4 fw-bold text-success" id="cartTotal">R$ 0,00</span>
                        </div>
                        <button class="btn btn-success w-100 py-2 fw-bold" onclick="finalizeOrder()">
                            FINALIZAR PEDIDO
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="liveToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <strong class="me-auto" id="toastTitle">Notificação</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body" id="toastMessage">
                Ação realizada com sucesso.
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <div class="modal fade" id="successModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Pedido Realizado!</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <div class="display-1 text-success">&check;</div>
                        <h4 class="fw-bold">Pedido #<span id="modalOrderId"></span></h4>
                    </div>
                    <ul class="list-group mb-3">
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            Cabeçalho do Pedido
                            <span class="badge bg-success rounded-pill">OK</span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            Itens Adicionados
                            <span id="modalItemsStatus" class="badge bg-secondary rounded-pill">-</span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            Financeiro (Parcela)
                            <span id="modalParcelaStatus" class="badge bg-secondary rounded-pill">-</span>
                        </li>
                    </ul>
                    <div id="modalErrors" class="alert alert-warning" style="display:none;font-size:0.9em;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary" onclick="window.location.reload()">Novo Pedido</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- ADMIN DASHBOARD SECTION -->
    <div class="container py-5 mt-5 border-top">
        <h3 class="mb-4 text-dark fw-bold"> Dashboard de Pedidos via WhatsApp (IA)</h3>
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Data/Hora</th>
                                <th>WhatsApp (JID)</th>
                                <th>Status</th>
                                <th>Pedido ERP (ID)</th>
                                <th>Detalhes / Erro</th>
                            </tr>
                        </thead>
                        <tbody id="logsTableBody">
                            <tr><td colspan="5" class="text-center">Carregando logs...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">
                    <button class="btn btn-sm btn-outline-secondary" onclick="loadLogs()">Atualizar Logs</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // --- Logs Loader ---
        function loadLogs() {
            $.post('ajax_handler.php', { action: 'get_logs' }, function(response) {
                const tbody = $('#logsTableBody');
                tbody.empty();
                
                if (!response || response.length === 0) {
                    tbody.append('<tr><td colspan="5" class="text-center text-muted">Nenhum registro encontrado.</td></tr>');
                    return;
                }

                response.forEach(log => {
                    let statusBadge = '<span class="badge bg-secondary">Tentativa</span>';
                    if (log.status === 'SUCESSO') statusBadge = '<span class="badge bg-success">Sucesso</span>';
                    if (log.status === 'ERRO') statusBadge = '<span class="badge bg-danger">Erro</span>';
                    
                    // Formata whatsapp removendo sufixo
                    let wa = log.remote_jid.replace('@s.whatsapp.net', '');
                    
                    let html = `
                        <tr>
                            <td>${log.data_hora}</td>
                            <td>${wa}</td>
                            <td>${statusBadge}</td>
                            <td class="fw-bold text-primary">${log.pedido_id_erp || '-'}</td>
                            <td class="small text-muted" style="max-width:300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="${log.detalhes}">
                                ${log.detalhes}
                            </td>
                        </tr>
                    `;
                    tbody.append(html);
                });
            }, 'json');
        }

        // Load logs on startup
        $(document).ready(function() {
            loadLogs();
        });

        let cart = [];
        let selectedClient = null;

        // --- Helpers ---
        function formatMoney(value) {
            return parseFloat(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        }
        
        function showLoading(show) {
            document.getElementById('loading').style.visibility = show ? 'visible' : 'hidden';
        }

        function showToast(title, message, isError = false) {
            $('#toastTitle').text(title);
            $('#toastMessage').text(message);
            const toastEl = document.getElementById('liveToast');
            if(isError) {
                toastEl.classList.add('bg-danger', 'text-white');
            } else {
                toastEl.classList.remove('bg-danger', 'text-white');
            }
            const toast = new bootstrap.Toast(toastEl);
            toast.show();
        }

        // --- Clients ---
        function searchClients() {
            const term = $('#clientSearch').val();
            showLoading(true);
            
            $.post('ajax_handler.php', { action: 'search_clients', term: term }, function(response) {
                showLoading(false);
                const results = response;
                const select = $('#clientSelect');
                select.empty().show();
                
                if (results.error) {
                    showToast('Erro', results.message, true);
                    return;
                }

                if (!Array.isArray(results) || results.length === 0) {
                     select.append('<option disabled>Nenhum cliente encontrado</option>');
                     return;
                }

                results.forEach(client => {
                    const name = client.cont_nome_fantasia || client.cont_razao_social || client.nome || client.razao_social || 'Sem Nome';
                    const id = client.id || client.cont_id;
                    select.append(`<option value="${id}" data-name="${name}">${name} (ID: ${id})</option>`);
                });
            }, 'json')
            .fail(function() { showLoading(false); showToast('Erro', 'Falha na comunicação', true); });
        }

        $('#clientSelect').change(function() {
            const id = $(this).val();
            const name = $(this).find(':selected').data('name');
            selectedClient = { id: id, name: name };
            
            $('#clientNameDisplay').text(name);
            $('#selectedClientBadge').show();
            // Hide select logic if wanted, keeping visible for changing
        });

        // --- Products ---
        function searchProducts() {
            const term = $('#productSearch').val();
            showLoading(true);

            $.post('ajax_handler.php', { action: 'search_products', term: term }, function(response) {
                showLoading(false);
                const container = $('#productsResults');
                container.empty();
                
                if (response.error) {
                    showToast('Erro', response.message, true);
                    return;
                }

                if (!Array.isArray(response) || response.length === 0) {
                    container.html('<div class="text-center py-3">Nenhum produto encontrado.</div>');
                    return;
                }

                response.forEach(prod => {
                    // Safe accessors - Adjusted for API fields (prod_*)
                    const price = prod.prod_precoVenda || prod.prod_preco || 0;
                    const name = prod.prod_descricao || prod.prod_nome || 'Produto Sem Nome';
                    const code = prod.prod_codigo || '';
                    const id = prod.prod_id || prod.id;
                    
                    // CRIAR ELEMENTO JQUERY PARA EVITAR ERROS DE ASPAS/ESCAPING
                    const itemDiv = $(`
                        <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-center product-card" style="cursor:pointer">
                            <div>
                                <h6 class="mb-0 text-break"></h6>
                                <small class="text-muted">Cód: </small>
                            </div>
                            <span class="fw-bold text-primary"></span>
                        </div>
                    `);

                    // Preencher texto seguramente via .text()
                    itemDiv.find('h6').text(name);
                    itemDiv.find('small').text('Cód: ' + code);
                    itemDiv.find('.text-primary').text(formatMoney(price));

                    // Anexar evento de clique direto no objeto (sem passar por string HTML)
                    itemDiv.on('click', function() {
                        addToCart(id, name, price);
                    });

                    container.append(itemDiv);
                });
            }, 'json')
            .fail(function() { showLoading(false); showToast('Erro', 'Falha na requisição de produtos', true); });
        }

        // --- Cart Logic ---
        function addToCart(id, name, price) {
            const existing = cart.find(item => item.id == id);
            if (existing) {
                existing.qty++;
            } else {
                cart.push({ id, name, price: parseFloat(price), qty: 1 });
            }
            renderCart();
        }

        function removeFromCart(index) {
            cart.splice(index, 1);
            renderCart();
        }

        function updateQty(index, qty) {
            if(qty <= 0) {
                removeFromCart(index);
                return;
            }
            cart[index].qty = qty;
            renderCart();
        }

        function renderCart() {
            const tbody = $('#cartTableBody');
            tbody.empty();
            let total = 0;
            let count = 0;

            cart.forEach((item, index) => {
                const subtotal = item.price * item.qty;
                total += subtotal;
                count += item.qty;

                const html = `
                    <tr>
                        <td class="ps-3">
                            <div class="text-truncate" style="max-width: 150px;" title="${item.name}">${item.name}</div>
                            <small class="text-muted">${formatMoney(item.price)}</small>
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm px-1 py-0 text-center" 
                                   value="${item.qty}" min="1" 
                                   onchange="updateQty(${index}, this.value)">
                        </td>
                        <td class="text-end pe-3">${formatMoney(subtotal)}</td>
                        <td>
                            <button class="btn btn-sm btn-link text-danger p-0" onclick="removeFromCart(${index})">&times;</button>
                        </td>
                    </tr>
                `;
                tbody.append(html);
            });

            if (cart.length === 0) {
                tbody.append('<tr><td colspan="4" class="text-center text-muted small py-3">Carrinho vazio</td></tr>');
            }

            $('#cartTotal').text(formatMoney(total));
            $('#cartCount').text(count);
        }

        // --- Finalize ---
        function finalizeOrder() {
            if (!selectedClient) {
                alert('Por favor, selecione um cliente primeiro.');
                return;
            }
            if (cart.length === 0) {
                alert('O carrinho está vazio.');
                return;
            }

            if (!confirm('Deseja realmente finalizar o pedido para ' + selectedClient.name + '?')) {
                return;
            }

            showLoading(true);

            const orderData = {
                cliente_id: selectedClient.id,
                items: cart
            };

            $.post('ajax_handler.php', { action: 'save_order', order: JSON.stringify(orderData) }, function(response) {
                showLoading(false);
                console.log(response);
                
                if (response.error) {
                    let msg = response.message;
                    if(response.response) msg += ' - ' + JSON.stringify(response.response);
                    showToast('Erro ao criar pedido', msg, true);
                    alert('Erro na API: ' + msg);
                } else {
                    // Success! Show Modal
                    $('#modalOrderId').text(response.id);
                    
                    // Items status
                    const itemsBadge = $('#modalItemsStatus');
                    if (response.item_errors && response.item_errors.length > 0) {
                        itemsBadge.removeClass('bg-success bg-secondary').addClass('bg-warning text-dark');
                        itemsBadge.text('Parcial (' + (response.total_items - response.item_errors.length) + '/' + response.total_items + ')');
                        
                        $('#modalErrors').show().html('<strong>Erros nos itens:</strong><br>' + response.item_errors.join('<br>'));
                    } else {
                        itemsBadge.removeClass('bg-warning bg-secondary text-dark').addClass('bg-success');
                        itemsBadge.text(response.total_items + ' itens OK');
                        $('#modalErrors').hide();
                    }

                    // Parcela status
                    const parcelaBadge = $('#modalParcelaStatus');
                    if (response.parcela_created) {
                        parcelaBadge.removeClass('bg-danger bg-secondary').addClass('bg-success');
                        parcelaBadge.text('Gerada');
                    } else {
                        parcelaBadge.removeClass('bg-success bg-secondary').addClass('bg-danger');
                        parcelaBadge.text('Falha');
                    }

                    const successModal = new bootstrap.Modal(document.getElementById('successModal'));
                    successModal.show();
                    
                    cart = [];
                    renderCart();
                    $('#selectedClientBadge').hide();
                    selectedClient = null;
                }
            }, 'json')
            .fail(function(xhr) { 
                showLoading(false); 
                alert('Erro 500 no processamento do pedido: ' + xhr.responseText); 
            });
        }
    </script>
</body>
</html>
