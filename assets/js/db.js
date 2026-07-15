/**
 * LA GÓTICA - IndexedDB Module
 * Almacenamiento local offline-first
 */

const DB = {
    DB_NAME: 'LaGoticaDB',
    DB_VERSION: 1,
    db: null,
    
    async init() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(this.DB_NAME, this.DB_VERSION);
            
            request.onupgradeneeded = (event) => {
                const db = event.target.result;
                
                if (!db.objectStoreNames.contains('sync_queue')) {
                    const store = db.createObjectStore('sync_queue', { keyPath: 'localId', autoIncrement: true });
                    store.createIndex('status', 'status', { unique: false });
                    store.createIndex('entity', 'entity', { unique: false });
                    store.createIndex('createdAt', 'createdAt', { unique: false });
                }
                
                if (!db.objectStoreNames.contains('offline_data')) {
                    const store = db.createObjectStore('offline_data', { keyPath: 'id' });
                    store.createIndex('type', 'type', { unique: false });
                }
                
                if (!db.objectStoreNames.contains('auth')) {
                    db.createObjectStore('auth', { keyPath: 'key' });
                }
            };
            
            request.onsuccess = (event) => {
                this.db = event.target.result;
                resolve();
            };
            
            request.onerror = (event) => {
                console.error('[DB] Error abriendo IndexedDB:', event.target.error);
                reject(event.target.error);
            };
        });
    },
    
    /**
     * Agregar operación a la cola de sincronización
     */
    async addToSyncQueue(operation) {
        const tx = this.db.transaction('sync_queue', 'readwrite');
        const store = tx.objectStore('sync_queue');
        
        await store.add({
            ...operation,
            status: 'pending',
            createdAt: new Date().toISOString(),
            retries: 0
        });
        
        // Actualizar contador en UI
        this.updateSyncBadge();
    },
    
    /**
     * Obtener operaciones pendientes
     */
    async getPendingSync() {
        const tx = this.db.transaction('sync_queue', 'readonly');
        const store = tx.objectStore('sync_queue');
        const index = store.index('status');
        return new Promise((resolve) => {
            const result = [];
            const request = index.openCursor('pending');
            request.onsuccess = (event) => {
                const cursor = event.target.result;
                if (cursor) {
                    result.push(cursor.value);
                    cursor.continue();
                } else {
                    resolve(result);
                }
            };
            request.onerror = () => resolve(result);
        });
    },
    
    /**
     * Marcar operación como sincronizada
     */
    async markSynced(localId) {
        const tx = this.db.transaction('sync_queue', 'readwrite');
        const store = tx.objectStore('sync_queue');
        store.delete(localId);
        this.updateSyncBadge();
    },
    
    /**
     * Guardar datos offline (caché local)
     */
    async saveOfflineData(type, id, data) {
        const tx = this.db.transaction('offline_data', 'readwrite');
        const store = tx.objectStore('offline_data');
        await store.put({ id: `${type}_${id}`, type, data, updatedAt: new Date().toISOString() });
    },
    
    /**
     * Obtener datos offline
     */
    async getOfflineData(type, id) {
        const tx = this.db.transaction('offline_data', 'readonly');
        const store = tx.objectStore('offline_data');
        return new Promise((resolve) => {
            const request = store.get(`${type}_${id}`);
            request.onsuccess = () => resolve(request.result?.data || null);
            request.onerror = () => resolve(null);
        });
    },
    
    /**
     * Actualizar badge de sincronización en la UI
     */
    async updateSyncBadge() {
        try {
            const pending = await this.getPendingSync();
            const count = pending.length;
            
            const indicator = document.querySelector('.sync-indicator');
            if (indicator) {
                if (count > 0) {
                    indicator.innerHTML = `📤 <span class="sync-count">${count} pendiente(s)</span>`;
                    indicator.classList.add('syncing');
                } else {
                    indicator.innerHTML = '✓ Sincronizado';
                    indicator.classList.remove('syncing');
                }
            }
        } catch {}
    },
    
    /**
     * Obtener token almacenado offline
     */
    async getToken() {
        const tx = this.db.transaction('auth', 'readonly');
        const store = tx.objectStore('auth');
        return new Promise((resolve) => {
            const request = store.get('token');
            request.onsuccess = () => resolve(request.result?.value || null);
            request.onerror = () => resolve(null);
        });
    },
    
    /**
     * Guardar token offline
     */
    async saveToken(token) {
        const tx = this.db.transaction('auth', 'readwrite');
        const store = tx.objectStore('auth');
        await store.put({ key: 'token', value: token });
    }
};

// Inicializar IndexedDB al cargar
document.addEventListener('DOMContentLoaded', () => DB.init().catch(console.warn));
