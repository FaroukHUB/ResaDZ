// Allège les photos de documents (passeport, permis) dans le téléphone avant l'envoi.
// Une photo de 8 à 12 Mo devient un JPEG net de moins d'1 Mo : la réservation passe, même avec un réseau lent.
(function () {
    const COTE_MAX = 2200, QUALITE = 0.86, SEUIL = 1.5 * 1024 * 1024, enCours = new Set();

    async function lire(file) {
        if (window.createImageBitmap) {
            try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* autre méthode */ }
        }
        const url = URL.createObjectURL(file), img = new Image();
        try { img.src = url; await img.decode(); return img; } finally { URL.revokeObjectURL(url); }
    }

    async function alleger(file) {
        const estImage = file.type.startsWith('image/') || /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name);
        const accepte = /^image\/(jpeg|png)$/.test(file.type);
        if (!estImage || (accepte && file.size <= SEUIL)) return file;
        const img = await lire(file), l = img.width, h = img.height, k = Math.min(1, COTE_MAX / Math.max(l, h));
        const c = document.createElement('canvas'); c.width = Math.round(l * k); c.height = Math.round(h * k);
        const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
        const blob = await new Promise((ok) => c.toBlob(ok, 'image/jpeg', QUALITE));
        if (!blob || (accepte && blob.size >= file.size)) return file;
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    }

    document.addEventListener('change', (e) => {
        const input = e.target;
        if (!input.matches || !input.matches('input[type=file][name^=client_]') || !input.files[0]) return;
        const file = input.files[0];
        const travail = alleger(file).then((leger) => {
            if (leger === file || input.files[0] !== file) return;
            const dt = new DataTransfer(); dt.items.add(leger); input.files = dt.files;
        }).catch(() => { /* photo illisible ici : on envoie l'original */ }).finally(() => enCours.delete(travail));
        enCours.add(travail);
    });

    // si on valide pendant l'allègement, l'envoi attend qu'il soit fini
    document.addEventListener('submit', (e) => {
        if (!enCours.size) return;
        e.preventDefault(); e.stopImmediatePropagation();
        const form = e.target, bouton = e.submitter;
        Promise.allSettled([...enCours]).then(() => form.requestSubmit(bouton || undefined));
    }, true);
})();
