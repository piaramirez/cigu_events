document.addEventListener('DOMContentLoaded', function () {
    const evTitle        = document.getElementById('evTitle');
    const evDd           = document.getElementById('evDd');
    const evMm           = document.getElementById('evMm');
    const evYyyy         = document.getElementById('evYyyy');
    const evTime         = document.getElementById('evTime');
    const evVenue        = document.getElementById('evVenue');
    const evNewVenue     = document.getElementById('evNewVenue');
    const evOrganizer    = document.getElementById('evOrganizer');
    const evNewOrganizer = document.getElementById('evNewOrganizer');
    const evUrl          = document.getElementById('evUrl');
    const evDesc         = document.getElementById('evDesc');

    const previewTitle     = document.getElementById('previewTitle');
    const previewDate      = document.getElementById('previewDate');
    const previewVenue     = document.getElementById('previewVenue');
    const previewOrganizer = document.getElementById('previewOrganizer');
    const previewDesc      = document.getElementById('previewDesc');
    const previewUrl       = document.getElementById('previewUrl');
    const previewImageBox  = document.getElementById('previewImageBox');

    if (!evTitle) return;

    function toggleNewInput(selectEl, inputEl) {
        if (!selectEl || !inputEl) return;
        const isNew = selectEl.value === '__new__';
        inputEl.style.display = isNew ? 'block' : 'none';
        if (isNew) inputEl.focus();
    }
    // Funcion que permite ir llenando la parte del live previe
    function updateLivePreview() {
        previewTitle.textContent = evTitle.value.trim() || '¿Cómo se llama el evento?';

        const dd   = evDd.value ? String(evDd.value).padStart(2, '0') : 'DD';
        const mm   = evMm.value ? String(evMm.value).padStart(2, '0') : 'MM';
        const yyyy = evYyyy.value || 'YYYY';
        const time = evTime.value || '--:--';
        previewDate.textContent = `${dd}/${mm}/${yyyy} | ${time} hrs`;

        if (evVenue.value === '__new__') {
            previewVenue.textContent = evNewVenue.value.trim() || 'Nuevo lugar...';
        } else {
            const venueText = evVenue.options[evVenue.selectedIndex]?.text;
            previewVenue.textContent = (evVenue.value && venueText) ? venueText : 'Por definir';
        }

        if (evOrganizer.value === '__new__') {
            previewOrganizer.textContent = evNewOrganizer.value.trim() || 'Nuevo participante...';
        } else {
            const orgText = evOrganizer.options[evOrganizer.selectedIndex]?.text;
            previewOrganizer.textContent = (evOrganizer.value && orgText) ? orgText : 'Por definir';
        }

        previewDesc.textContent = evDesc.value.trim() || 'Cuéntanos sobre el evento...';
        previewUrl.href = evUrl.value.trim() || '#';
    }

    evVenue.addEventListener('change', () => {
        toggleNewInput(evVenue, evNewVenue);
        updateLivePreview();
    });

    evOrganizer.addEventListener('change', () => {
        toggleNewInput(evOrganizer, evNewOrganizer);
        updateLivePreview();
    });

    [evTitle, evDd, evMm, evYyyy, evTime, evNewVenue, evNewOrganizer, evUrl, evDesc].forEach(el => {
        if (el) {
            el.addEventListener('input', updateLivePreview);
            el.addEventListener('change', updateLivePreview);
        }
    });

    updateLivePreview();

    // Al darle en crear y continua muestra las demás opciones
    const btnToggleStep2 = document.getElementById('btnToggleStep2');
    const step2Box       = document.getElementById('ciguStep2Box');

    if (btnToggleStep2 && step2Box) {
        btnToggleStep2.addEventListener('click', function () {
            const isOpen = step2Box.classList.toggle('is-open');
            btnToggleStep2.textContent = isOpen
                ? 'Ocultar detalles adicionales ↑'
                : 'Crear (Continuar con URL, Imagen y Descripción) ↓';
        });
    }
    /**
     * Boron que nos permite crear, guardar, rechazar y publicar
     */
    const submitActionInput = document.getElementById('ciguSubmitAction');
    document.querySelectorAll('button[data-action]').forEach(btn => {
        btn.addEventListener('click', function () {
            if (submitActionInput) {
                submitActionInput.value = this.getAttribute('data-action');
            }
        });
    });

    // Abre la galría de wordpres
    const btnUploadImg = document.getElementById('btnUploadImg');
    const evImageId    = document.getElementById('evImageId');
    let mediaFrame;

    if (btnUploadImg && typeof wp !== 'undefined' && wp.media) {
        btnUploadImg.addEventListener('click', function (e) {
            e.preventDefault();
            if (mediaFrame) {
                mediaFrame.open();
                return;
            }
            mediaFrame = wp.media({
                title: 'Selecciona o sube la imagen del evento',
                button: { text: 'Usar esta imagen' },
                multiple: false
            });
            mediaFrame.on('select', function () {
                const attachment = mediaFrame.state().get('selection').first().toJSON();
                evImageId.value = attachment.id;
                previewImageBox.style.backgroundImage = `url('${attachment.url}')`;
                const placeholder = document.getElementById('previewPlaceholder');
                if (placeholder) placeholder.style.display = 'none';
            });
            mediaFrame.open();
        });
    }
});