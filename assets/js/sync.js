/**
 * LA GÓTICA - Sync Module
 * Sincronización automática offline/online
 */

const Sync = {
    isSyncing: false,
    syncInterval: null,
    
    /**
     * Iniciar monitoreo de sincronización
     */
    start() {
        // Sincronizar al reconectar
        window.addEventListener('online', () => this.sync());
        
        // Sincronizar cada 30 segundos si hay conexión
        this.syncInterval = setInterval(() => {
            if (navigator.onLine) this.sync();
        }, 30000);
        
        // Sincronizar al inicio
        setTimeout(() => this.sync(), 2000);
    },
    
    /**
     * Ejecutar sincronización de operaciones pendientes
     */
    async sync() {
        if (this.isSyncing || !navigator.onLine) return;
        this.isSyncing = true;
        
        try {
            const pending = await DB.getPendingSync();
            if (pending.length === 0) {
                this.isSyncing = false;
                return;
            }
            
            const indicator = document.querySelector('.sync-indicator');
            if (indicator) {
                indicator.innerHTML = '🔄 Sincronizando...';
                indicator.classList.add('syncing');
            }
            
            // Agrupar por tipo de operación
            const payments = pending.filter(p => p.entity === 'payment');
            
            // Sincronizar abonos masivamente
            if (payments.length > 0) {
                await this.syncPayments(payments);
            }
            
            this.isSyncing = false;
            await DB.updateSyncBadge();
            
        } catch (error) {
            console.error('[Sync] Error:', error);
            this.isSyncing = false;
        }
    },
    
    /**
     * Sincronizar abonos offline
     */
    async syncPayments(payments) {
        try {
            const abonos = payments.map(p => ({
                id: p.data.id,
                cartulina_id: p.data.cartulina_id,
                monto: p.data.monto,
                fecha_pago: p.data.fecha_pago,
                hora_pago: p.data.hora_pago || new Date().toTimeString().split(' ')[0].substring(0,5)
            }));
            
            const res = await API.syncPayments({ abonos });
            
            if (res.data.synced > 0) {
                // Marcar como sincronizados
                for (const p of payments) {
                    await DB.markSynced(p.localId);
                }
                
                // Actualizar UI si estamos en la vista de detalle
                if (window.location.hash.includes('loan-cards/detail')) {
                    const container = document.getElementById('page-content');
                    await LoanCards.renderDetail(container);
                }
            }
            
        } catch (error) {
            console.error('[Sync] Error sync payments:', error);
        }
    },
    
    /**
     * Registrar un abono offline (primero en IndexedDB, intenta sincronizar)
     */
    async savePaymentOffline(paymentData) {
        // Generar UUID local
        const localId = Utils.generateUUID();
        
        await DB.addToSyncQueue({
            entity: 'payment',
            action: 'create',
            data: {
                id: localId,
                ...paymentData
            }
        });
        
        // Intentar sincronizar inmediatamente
        if (navigator.onLine) {
            await this.sync();
        } else {
            Utils.showToast('Abono guardado offline. Se sincronizará cuando haya conexión.', 'warning');
        }
        
        return localId;
    }
};

// Iniciar sincronización automática
document.addEventListener('DOMContentLoaded', () => Sync.start());
