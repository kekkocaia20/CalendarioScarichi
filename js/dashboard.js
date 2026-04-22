/**
 * Logica per la gestione del Calendario Prenotazioni
 */

let modalPren, modalConf;

document.addEventListener('DOMContentLoaded', function() {
    // Inizializzazione Modal
    modalPren = new bootstrap.Modal(document.getElementById('modalPrenotazione'));
    modalConf = new bootstrap.Modal(document.getElementById('modalConfermaElimina'));

    // --- Gestione Checkbox Confermato/Rifiutato ---
    const btnConfermato = document.getElementById('f_confermed');
    const btnRifiutato = document.getElementById('f_rifiutato');
    const wrapperNote = document.getElementById('wrapper_note');

    if (btnConfermato && btnRifiutato) {
        btnConfermato.addEventListener('change', function() {
            if (this.checked) {
                btnRifiutato.checked = false;
                wrapperNote.classList.add('d-none');
            }
        });

        btnRifiutato.addEventListener('change', function() {
            if (this.checked) {
                btnConfermato.checked = false;
                wrapperNote.classList.remove('d-none');
            } else {
                wrapperNote.classList.add('d-none');
            }
        });
    }

    // Set Sede da variabile globale
    const fSede = document.getElementById('f_sede');
    if (fSede && window.appConfig && window.appConfig.nomeSede) {
        fSede.value = window.appConfig.nomeSede;
    }

    // --- Configurazione FullCalendar ---
    var calendarEl = document.getElementById('calendar');
    if (!calendarEl) return;

    const headerMobile = { left: 'prev,next today', center: 'title', right: '' };
    const headerDesktop = { left: 'prev,next today', center: 'title', right: 'dayGridMonth,dayGridWeek' };

    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: window.innerWidth < 768 ? 'listWeek' : 'dayGridMonth',
        handleWindowResize: true,
        windowResize: function(arg) {
            if (window.innerWidth < 768) {
                calendar.changeView('listWeek');
                calendar.setOption('headerToolbar', headerMobile);
            } else {
                calendar.changeView('dayGridMonth');
                calendar.setOption('headerToolbar', headerDesktop);
            }
        },
        headerToolbar: window.innerWidth < 768 ? headerMobile : headerDesktop,
        locale: 'it',
        hiddenDays: [0, 6], // Nasconde Sabato e Domenica
        allDaySlot: true,
        displayEventTime: false, 
        navLinks: true, 
        events: window.appData.eventi || [],
        
        eventClick: function(info) { 
            apriModifica(info.event.extendedProps); 
        },
        
        dayHeaderContent: function(arg) {
            let d = arg.date;
            let dateStr = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            let total = window.appData.totaliGiorno[dateStr];
            
            if (total && (arg.view.type === 'dayGridWeek' || arg.view.type === 'listWeek')) {
                return { html: arg.text + ` <span class="badge bg-primary ms-1">${total} bancali</span>` };
            }
            return arg.text;
        },
        
        dayCellContent: function(arg) {
            let d = arg.date;
            let dateStr = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            let total = window.appData.totaliGiorno[dateStr];
            let oggi = new Date();
            oggi.setHours(0, 0, 0, 0);
            
            let html = `<div class="fc-daygrid-day-number">${arg.dayNumberText}</div>`;
            
            if (arg.view.type === 'dayGridMonth') {
                html += `<div class="mt-1 d-flex flex-column align-items-center gap-1">`;
                if (total) {
                    html += `<span class="badge bg-primary shadow-sm" style="font-size: 0.85rem;">${total} bancali</span>`;
                }
                if (d >= oggi) {
                    html += `<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" style="font-size:0.75rem;" onclick="apriNuovoPerData('${dateStr}')">+ Agg</button>`;
                }
                html += `</div>`;
            }
            return { html: html };
        },
        
        eventContent: function(arg) {
            let props = arg.event.extendedProps;
            let transportIcon = props.is_container ? '<i class="bi bi-box-seam me-2"></i>' : '<i class="bi bi-truck me-2"></i>';
            let statusHtml = '';
            let cardBg = 'bg-white';
            let borderColor = 'border-light';
            let noteHtml = '';

            if (props.is_rifiutato == 1) {
                cardBg = 'bg-danger bg-opacity-10';
                borderColor = 'border-danger';
                statusHtml = '<span class="ms-auto text-danger" title="Rifiutato"><i class="bi bi-x-circle-fill"></i></span>';
                if (props.note_rifiuto) {
                    noteHtml = `<div class="text-danger small mt-2 border-top border-danger pt-1 opacity-75">
                                    <strong>Motivo:</strong> ${props.note_rifiuto}
                                </div>`;
                }
            } else if (props.is_confermed == 1) {
                cardBg = 'bg-success bg-opacity-10';
                borderColor = 'border-success';
                statusHtml = '<span class="ms-auto text-success" title="Confermato"><i class="bi bi-check-circle-fill"></i></span>';
            } else if (props.is_container == 1) {
                cardBg = 'bg-info bg-opacity-10'; 
                borderColor = 'border-info';
            }

            let rawMittenti = props.raw_mittenti || "";
            let mittentiHtml = rawMittenti.split('||').map(m => {
                let p = m.split('|');
                return `<div class="d-flex align-items-center mb-1"><i class="bi bi-building text-muted me-2 small"></i><span class="text-truncate text-secondary small">${p[0]}</span><span class="ms-auto fw-bold text-dark small">(${p[1]})</span></div>`;
            }).join('');

            let dataPrenotazioneInfo = props.data_raw ? `<div class="d-flex align-items-center text-muted small mb-2"><i class="bi bi-calendar-event me-2"></i><span>Pren.: ${props.data_raw}</span></div>` : '';

            let mainDiv = document.createElement('div');
            mainDiv.className = `p-2 shadow-sm rounded-3 border ${cardBg} ${borderColor} w-100`;
            mainDiv.innerHTML = `
                <div class="d-flex align-items-center mb-2 pb-1 border-bottom">
                    ${transportIcon}
                    <span class="fw-bold text-dark text-uppercase text-truncate" style="font-size:0.85rem;">${props.vettore}</span>
                    ${statusHtml}
                </div>
                ${dataPrenotazioneInfo}
                <div class="p-1 bg-white bg-opacity-75 rounded border">
                    ${mittentiHtml}
                </div>
                ${noteHtml}`;
                
            return { domNodes: [mainDiv] };
        }
    });
    calendar.render();
});

// --- Funzioni Globali (Accessibili dai pulsanti HTML) ---

window.aggiungiRiga = function(n = '', b = '') {
    const div = document.createElement('div');
    div.className = 'row g-2 mb-2 align-items-center';
    div.innerHTML = `
        <div class="col-8"><input type="text" name="mittente_nome[]" class="form-control form-control-sm" list="list-mittenti" value="${n}" required></div>
        <div class="col-3"><input type="number" name="bancali[]" class="form-control form-control-sm" value="${b}" required></div>
        <div class="col-1 text-end"><button type="button" class="btn btn-sm text-danger" onclick="this.closest('.row').remove()"><i class="bi bi-trash"></i></button></div>
    `;
    document.getElementById('container-mittenti').appendChild(div);
};

window.apriNuovo = function() {
    document.getElementById('formPrenotazione').reset();
    document.getElementById('f_container').checked = false; 
    document.getElementById('f_confermed').checked = false; 
    document.getElementById('f_rifiutato').checked = false; 
    document.getElementById('f_note_rifiuto').value = ''; 
    
    document.getElementById('wrapper_note').classList.add('d-none');
    document.getElementById('wrapper_conferma').classList.add('d-none');
    document.getElementById('wrapper_rifiutato').classList.add('d-none');
    
    document.getElementById('f_data_scarico').value = ''; 
    document.getElementById('container-mittenti').innerHTML = '';
    document.getElementById('old_v').value = '';
    document.getElementById('btnElimina').classList.add('d-none');
    
    document.getElementById('modalHeader').className = 'modal-header bg-primary text-white';
    aggiungiRiga();
    modalPren.show();
};

window.apriModifica = function(data) {
    document.getElementById('container-mittenti').innerHTML = '';
    document.getElementById('f_vettore').value = data.vettore;
    document.getElementById('f_sede').value = data.sede;
    document.getElementById('f_data').value = data.data_raw;
    document.getElementById('f_data_scarico').value = data.data_scarico || '';
    document.getElementById('f_container').checked = (data.is_container == 1); 
    document.getElementById('f_confermed').checked = (data.is_confermed == 1); 
    
    document.getElementById('wrapper_conferma').classList.remove('d-none');
    document.getElementById('wrapper_rifiutato').classList.remove('d-none');
    
    let isRifiutato = (data.is_rifiutato == 1);
    document.getElementById('f_rifiutato').checked = isRifiutato; 
    document.getElementById('f_note_rifiuto').value = data.note_rifiuto || ''; 
    
    if(isRifiutato) {
        document.getElementById('wrapper_note').classList.remove('d-none');
    } else {
        document.getElementById('wrapper_note').classList.add('d-none');
    }

    document.getElementById('old_v').value = data.id_v;
    document.getElementById('old_s').value = data.id_s;
    document.getElementById('old_d').value = data.data_raw;
    
    if(data.raw_mittenti) {
        data.raw_mittenti.split('||').forEach(m => { 
            let p = m.split('|'); 
            aggiungiRiga(p[0], p[1]); 
        });
    }
    document.getElementById('btnElimina').classList.remove('d-none');
    document.getElementById('modalHeader').className = 'modal-header bg-primary text-white';
    modalPren.show();
};

window.chiediConferma = function() { modalPren.hide(); modalConf.show(); };

window.eseguiEliminazione = function() {
    const v = document.getElementById('old_v').value;
    const s = document.getElementById('old_s').value;
    const d = document.getElementById('old_d').value;
    window.location.href = `?delete_group=1&v=${v}&s=${s}&d=${d}`;
};

window.apriNuovoPerData = function(dataSelezionata) {
    apriNuovo(); 
    document.getElementById('f_data_scarico').value = dataSelezionata;
    document.getElementById('f_data').value = new Date().toISOString().split('T')[0];
};