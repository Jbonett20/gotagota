/**
 * LA GÓTICA - Payments Component
 * Registro rápido de abonos (integrado en loan-cards detail)
 */

const Payments = {
    /**
     * Registrar un abono rápido desde el detalle de cartulina
     */
    async quickPay(cardId) {
        const monto = parseFloat(document.getElementById('payment-monto').value);
        const fecha = document.getElementById('payment-fecha').value;
        const hora = document.getElementById('payment-hora').value;
        
        if (!monto || monto <= 0) {
            Utils.showToast('Ingrese un monto válido', 'error');
            return;
        }
        
        if (!fecha) {
            Utils.showToast('Seleccione una fecha', 'error');
            return;
        }
        
        try {
            const res = await API.createPayment({
                cartulina_id: cardId,
                monto: monto,
                fecha_pago: fecha,
                hora_pago: hora || undefined
            });
            
            Utils.showToast(res.message, res.data.cartulina_estado === 'pagada' ? 'success' : 'success');
            
            // Recargar detalle
            const container = document.getElementById('page-content');
            await LoanCards.renderDetail(container);
            
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    /**
     * Render (placeholder - la vista está integrada en loan-cards)
     */
    async render(container) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon">💳</div>
                <h3>Gestión de Abonos</h3>
                <p>Los abonos se registran desde el detalle de cada cartulina.</p>
                <a class="btn btn-primary" href="#loan-cards">Ver Cartulinas</a>
            </div>
        `;
    }
};
