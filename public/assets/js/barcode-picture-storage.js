/**
 * MYSLIP.IN — Local Browser Storage Engine for Barcode-wise Item Pictures (Cloud Edition)
 *
 * Keeps captured/selected product photographs strictly in local browser/device storage:
 *  1. File System Access API (user-selected local folder, persisted DirectoryHandle in IndexedDB)
 *  2. Origin Private File System (OPFS — navigator.storage.getDirectory())
 *  3. IndexedDB Blob Store fallback (guaranteed persistence across browsers without OPFS/FSA)
 *
 * Image binaries are NEVER uploaded to the Cloud server. Only safe metadata & storage_ref are saved in MySQL.
 */
(function (window) {
    'use strict';

    const IDB_NAME = 'myslip_barcode_pictures_v1';
    const IDB_VERSION = 1;
    const STORE_HANDLES = 'handles';
    const STORE_BLOBS = 'blobs';
    const FOLDER_HANDLE_KEY = 'local_picture_dir_handle';

    function openDb() {
        return new Promise((resolve, reject) => {
            if (!window.indexedDB) {
                return reject(new Error('IndexedDB is not supported in this browser.'));
            }
            const req = window.indexedDB.open(IDB_NAME, IDB_VERSION);
            req.onupgradeneeded = function (e) {
                const db = e.target.result;
                if (!db.objectStoreNames.contains(STORE_HANDLES)) {
                    db.createObjectStore(STORE_HANDLES);
                }
                if (!db.objectStoreNames.contains(STORE_BLOBS)) {
                    db.createObjectStore(STORE_BLOBS);
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error || new Error('Failed to open local picture database.'));
        });
    }

    async function idbGet(storeName, key) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readonly');
            const req = tx.objectStore(storeName).get(key);
            req.onsuccess = () => resolve(req.result ?? null);
            req.onerror = () => reject(req.error);
        });
    }

    async function idbPut(storeName, key, val) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readwrite');
            tx.objectStore(storeName).put(val, key);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    async function idbDelete(storeName, key) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readwrite');
            tx.objectStore(storeName).delete(key);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    function sanitizeSegment(str, fallback) {
        const cleaned = String(str || '').replace(/[^A-Za-z0-9._-]/g, '_').replace(/\.+/g, '.').replace(/^_+|_+$/g, '');
        return (cleaned || fallback).slice(0, 60);
    }

    function extFromMime(mime) {
        const m = String(mime || '').toLowerCase();
        if (m === 'image/png') return 'png';
        if (m === 'image/webp') return 'webp';
        return 'jpg';
    }

    function randomHex(bytes) {
        const arr = new Uint8Array(bytes || 8);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(arr);
        } else {
            for (let i = 0; i < arr.length; i++) arr[i] = Math.floor(Math.random() * 256);
        }
        return Array.from(arr).map(b => b.toString(16).padStart(2, '0')).join('');
    }

    function getDeviceLabel() {
        const ua = navigator.userAgent || '';
        let browser = 'Browser';
        if (/Edg\//i.test(ua)) browser = 'Edge';
        else if (/Chrome\//i.test(ua) && !/Chromium/i.test(ua)) browser = 'Chrome';
        else if (/Firefox\//i.test(ua)) browser = 'Firefox';
        else if (/Safari\//i.test(ua)) browser = 'Safari';

        let os = 'Device';
        if (/Windows/i.test(ua)) os = 'Windows';
        else if (/Android/i.test(ua)) os = 'Android';
        else if (/iPhone|iPad|iPod/i.test(ua)) os = 'iOS';
        else if (/Macintosh|Mac OS/i.test(ua)) os = 'macOS';
        else if (/Linux/i.test(ua)) os = 'Linux';

        return `${browser} on ${os}`;
    }

    function supportsFsa() {
        return typeof window.showDirectoryPicker === 'function';
    }

    function supportsOpfs() {
        return !!(navigator.storage && typeof navigator.storage.getDirectory === 'function');
    }

    async function pickLocalFolder() {
        if (!supportsFsa()) {
            throw new Error('Local folder selection (File System Access API) is supported in Chromium browsers (Chrome, Edge, Brave) over HTTPS/localhost. Please use Browser OPFS mode on this browser.');
        }
        const handle = await window.showDirectoryPicker({
            id: 'myslip-item-pictures',
            mode: 'readwrite',
            startIn: 'pictures'
        });
        await idbPut(STORE_HANDLES, FOLDER_HANDLE_KEY, handle);
        return {
            hasHandle: true,
            folderName: handle.name || 'Selected Folder',
            permission: 'granted'
        };
    }

    async function getFolderHandleStatus() {
        if (!supportsFsa()) {
            return { supported: false, hasHandle: false, folderName: '', permission: 'unsupported' };
        }
        try {
            const handle = await idbGet(STORE_HANDLES, FOLDER_HANDLE_KEY);
            if (!handle) {
                return { supported: true, hasHandle: false, folderName: '', permission: 'none' };
            }
            let perm = 'prompt';
            if (typeof handle.queryPermission === 'function') {
                perm = await handle.queryPermission({ mode: 'readwrite' });
            }
            return {
                supported: true,
                hasHandle: true,
                folderName: handle.name || 'Selected Folder',
                permission: perm
            };
        } catch (_) {
            return { supported: true, hasHandle: false, folderName: '', permission: 'none' };
        }
    }

    async function ensureFolderPermission(handle, mode) {
        if (!handle) return false;
        const opts = { mode: mode || 'read' };
        if (typeof handle.queryPermission === 'function') {
            const q = await handle.queryPermission(opts);
            if (q === 'granted') return true;
        }
        if (typeof handle.requestPermission === 'function') {
            const r = await handle.requestPermission(opts);
            return r === 'granted';
        }
        return false;
    }

    async function writeToDirectoryHandle(rootHandle, relativePath, blob) {
        const parts = relativePath.split('/').filter(Boolean);
        const fileName = parts.pop();
        let dir = rootHandle;
        for (const seg of parts) {
            dir = await dir.getDirectoryHandle(seg, { create: true });
        }
        const fileHandle = await dir.getFileHandle(fileName, { create: true });
        const writable = await fileHandle.createWritable();
        await writable.write(blob);
        await writable.close();
        return true;
    }

    async function readFromDirectoryHandle(rootHandle, relativePath) {
        const parts = relativePath.split('/').filter(Boolean);
        const fileName = parts.pop();
        let dir = rootHandle;
        for (const seg of parts) {
            dir = await dir.getDirectoryHandle(seg, { create: false });
        }
        const fileHandle = await dir.getFileHandle(fileName, { create: false });
        return await fileHandle.getFile();
    }

    async function deleteFromDirectoryHandle(rootHandle, relativePath) {
        try {
            const parts = relativePath.split('/').filter(Boolean);
            const fileName = parts.pop();
            let dir = rootHandle;
            for (const seg of parts) {
                dir = await dir.getDirectoryHandle(seg, { create: false });
            }
            await dir.removeEntry(fileName);
        } catch (_) {}
    }

    /**
     * Save captured/uploaded image Blob into local browser storage (FSA -> OPFS -> IndexedDB).
     */
    async function saveImage(opts) {
        const companyId = parseInt(opts.companyId || 0, 10) || 0;
        const barcode = sanitizeSegment(opts.barcode || 'unit', 'unit');
        const blob = opts.blob;
        if (!(blob instanceof Blob) || blob.size <= 0) {
            throw new Error('Invalid image data.');
        }

        const mime = (blob.type && ['image/jpeg', 'image/png', 'image/webp'].includes(blob.type.toLowerCase()))
            ? blob.type.toLowerCase()
            : 'image/jpeg';
        const ext = extFromMime(mime);
        const origName = sanitizeSegment(opts.originalFilename || `barcode_${barcode}.${ext}`, `barcode_${barcode}.${ext}`);
        const uniqueFile = `bc_${barcode}_${Date.now()}_${randomHex(5)}.${ext}`;
        const relPath = `company_${companyId}/${uniqueFile}`;
        const preferredMode = String(opts.preferredMode || 'browser_opfs');

        let driverUsed = '';

        // 1. Try File System Access API folder if configured
        if (preferredMode === 'browser_fsa' && supportsFsa()) {
            try {
                const handle = await idbGet(STORE_HANDLES, FOLDER_HANDLE_KEY);
                if (handle && await ensureFolderPermission(handle, 'readwrite')) {
                    await writeToDirectoryHandle(handle, relPath, blob);
                    driverUsed = 'browser_fsa';
                }
            } catch (fsaErr) {
                console.warn('FSA local folder write fallback to OPFS/IDB:', fsaErr);
            }
        }

        // 2. Try Origin Private File System (OPFS)
        if (!driverUsed && supportsOpfs()) {
            try {
                const opfsRoot = await navigator.storage.getDirectory();
                await writeToDirectoryHandle(opfsRoot, `myslip_barcode_pictures/${relPath}`, blob);
                driverUsed = 'browser_opfs';
            } catch (opfsErr) {
                console.warn('OPFS write fallback to IndexedDB:', opfsErr);
            }
        }

        // 3. Guaranteed IndexedDB Blob fallback
        if (!driverUsed) {
            await idbPut(STORE_BLOBS, relPath, {
                blob,
                mime_type: mime,
                saved_at: Date.now()
            });
            driverUsed = 'browser_idb';
        }

        return {
            storage_driver: driverUsed,
            storage_ref: relPath,
            mime_type: mime,
            file_size: blob.size,
            original_filename: origName,
            device_label: getDeviceLabel(),
            previewUrl: URL.createObjectURL(blob)
        };
    }

    /**
     * Load a previously saved local image Blob from browser storage (FSA / OPFS / IndexedDB).
     */
    async function loadImage(opts) {
        const driver = String(opts.storage_driver || '');
        const relPath = String(opts.storage_ref || '').replace(/^\/+/, '');
        if (!relPath || relPath.includes('..')) {
            return { ok: false, reason: 'Invalid local image reference.' };
        }

        try {
            if (driver === 'browser_fsa') {
                if (!supportsFsa()) {
                    return {
                        ok: false,
                        needsFolderReconnect: false,
                        reason: 'This photograph was saved to a local computer folder using Chrome/Edge File System Access API, which is not supported in this browser.'
                    };
                }
                const handle = await idbGet(STORE_HANDLES, FOLDER_HANDLE_KEY);
                if (!handle) {
                    return {
                        ok: false,
                        needsFolderReconnect: true,
                        reason: 'No local picture folder is connected on this browser yet. Click "Reconnect Local Folder" to select the folder containing your saved item photos.'
                    };
                }
                const granted = await ensureFolderPermission(handle, 'read');
                if (!granted) {
                    return {
                        ok: false,
                        needsFolderReconnect: true,
                        reason: 'Folder read permission was not granted. Click "Reconnect Local Folder" to allow viewing saved photos.'
                    };
                }
                const file = await readFromDirectoryHandle(handle, relPath);
                return { ok: true, blob: file, objectUrl: URL.createObjectURL(file) };
            }

            if (driver === 'browser_opfs') {
                if (!supportsOpfs()) {
                    return { ok: false, reason: 'Origin Private File System (OPFS) is unavailable in this browser.' };
                }
                const opfsRoot = await navigator.storage.getDirectory();
                const file = await readFromDirectoryHandle(opfsRoot, `myslip_barcode_pictures/${relPath}`);
                return { ok: true, blob: file, objectUrl: URL.createObjectURL(file) };
            }

            if (driver === 'browser_idb') {
                const rec = await idbGet(STORE_BLOBS, relPath);
                if (rec && rec.blob instanceof Blob) {
                    return { ok: true, blob: rec.blob, objectUrl: URL.createObjectURL(rec.blob) };
                }
                return { ok: false, reason: 'Photo was not found in this browser\'s local storage.' };
            }

            return { ok: false, reason: 'Unsupported local storage driver.' };
        } catch (err) {
            return {
                ok: false,
                needsFolderReconnect: driver === 'browser_fsa',
                reason: 'Photograph file was not found in this browser/device\'s local storage. It may have been captured on another computer or browser profile.'
            };
        }
    }

    async function deleteImage(opts) {
        const driver = String(opts.storage_driver || '');
        const relPath = String(opts.storage_ref || '').replace(/^\/+/, '');
        if (!relPath || relPath.includes('..')) return;
        try {
            if (driver === 'browser_fsa' && supportsFsa()) {
                const handle = await idbGet(STORE_HANDLES, FOLDER_HANDLE_KEY);
                if (handle && await ensureFolderPermission(handle, 'readwrite')) {
                    await deleteFromDirectoryHandle(handle, relPath);
                }
            } else if (driver === 'browser_opfs' && supportsOpfs()) {
                const opfsRoot = await navigator.storage.getDirectory();
                await deleteFromDirectoryHandle(opfsRoot, `myslip_barcode_pictures/${relPath}`);
            } else if (driver === 'browser_idb') {
                await idbDelete(STORE_BLOBS, relPath);
            }
        } catch (_) {}
    }

    window.MyslipBarcodePictureStorage = {
        supportsFsa,
        supportsOpfs,
        getDeviceLabel,
        pickLocalFolder,
        getFolderHandleStatus,
        saveImage,
        loadImage,
        deleteImage
    };
})(window);
