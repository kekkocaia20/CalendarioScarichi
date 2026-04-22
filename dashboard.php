<?php
session_start();
require_once 'config.php';

// --- LOGICA DI LOGIN ---
$errore_login = "";
if (isset($_POST['login'])) {
    $user_input = $conn->real_escape_string($_POST['user']);
    $pass_input = $_POST['password'];

    $sql_user = "SELECT u.*, s.nome_sede 
                 FROM utente u 
                 LEFT JOIN sede s ON u.id_sede = s.id 
                 WHERE u.user = '$user_input' LIMIT 1";
    $res = $conn->query($sql_user);
    
    if ($res->num_rows > 0) {
        $u = $res->fetch_assoc();
        if (password_verify($pass_input, $u['password'])) {
            $_SESSION['user_logged'] = true;
            $_SESSION['username']    = $u['user'];
            $_SESSION['ruolo']       = strtolower($u['stato']); // Assicuro minuscolo per controlli
            $_SESSION['id_sede']     = $u['id_sede'];     
            $_SESSION['nome_sede']   = $u['nome_sede'];   
            header("Location: dashboard.php"); exit;
        } else {
            $errore_login = "Password errata.";
        }
    } else {
        $errore_login = "Utente non trovato.";
    }
}

// --- LOGICA DI LOGOUT ---
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: dashboard.php"); exit;
}

if (!isset($_SESSION['user_logged'])): 
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Login - Dashboard Scarichi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="icon" href="img/logo.png" type="image/png">
    <style>
        body { background: #f8fafc; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; font-family: 'Inter', sans-serif; }
        .login-card { width: 100%; max-width: 400px; padding: 2.5rem; border-radius: 15px; background: white; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
        .btn-primary { background-color: #0d6efd; border: none; padding: 0.8rem; }
    </style>
</head>
<body>
    <div class="login-card text-center">
        <img src="img/logo.png" alt="Logo" style="width: 70px; margin-bottom: 1.5rem;">
        <h4 class="fw-bold mb-4">Accesso Dashboard</h4>
        <?php if($errore_login): ?>
            <div class="alert alert-danger small"><?php echo $errore_login; ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="mb-3 text-start">
                <label class="form-label small fw-bold text-uppercase text-secondary">Username</label>
                <input type="text" name="user" class="form-control" required>
            </div>
            <div class="mb-4 text-start">
                <label class="form-label small fw-bold text-uppercase text-secondary">Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <button type="submit" name="login" class="btn btn-primary w-100 fw-bold">ACCEDI</button>
        </form>
    </div>
</body>
</html>
<?php 
exit; 
endif;

// --- IMPOSTAZIONE FILTRI ---
$is_admin = ($_SESSION['ruolo'] === 'admin'); // Controlla il nome del ruolo admin nel tuo DB

// Filtro Sede
$sede_corrente = $_SESSION['id_sede'];
if ($is_admin && !empty($_GET['f_sede'])) {
    $sede_corrente = $conn->real_escape_string($_GET['f_sede']);
}

// Filtro Vettore e Mittente
$filtro_vettore = !empty($_GET['f_vettore']) ? $conn->real_escape_string($_GET['f_vettore']) : '';
$filtro_mittente = !empty($_GET['f_mittente']) ? $conn->real_escape_string($_GET['f_mittente']) : '';

// Costruisco la base WHERE per filtrare i dati dinamicamente
$base_where = "id_sede = '$sede_corrente'";
$alias_where = "L.id_sede = '$sede_corrente'";

if ($filtro_vettore) {
    $base_where .= " AND id_vettore = '$filtro_vettore'";
    $alias_where .= " AND L.id_vettore = '$filtro_vettore'";
}
if ($filtro_mittente) {
    $base_where .= " AND id_mittente = '$filtro_mittente'";
    $alias_where .= " AND L.id_mittente = '$filtro_mittente'";
}


// --- QUERY PER LE CARD ANALITICHE ---
$oggi = date('Y-m-d');
$mese_corrente = date('m');
$anno_corrente = date('Y');

// 1. Totale Giornaliero
$res_oggi = $conn->query("SELECT SUM(bancali) as totale 
FROM LOG_INSERT 
WHERE DATE(COALESCE(data_scarico, data_prenotazione)) = '$oggi'
AND $base_where");
$totale_oggi = $res_oggi->fetch_assoc()['totale'] ?? 0;

// 2. Media Mensile
$sql_media = "SELECT AVG(somma_giornaliera) as media FROM (
    SELECT SUM(bancali) as somma_giornaliera 
    FROM LOG_INSERT 
    WHERE MONTH(COALESCE(data_scarico, data_prenotazione)) = '$mese_corrente' 
    AND YEAR(COALESCE(data_scarico, data_prenotazione)) = '$anno_corrente'
    AND DAYOFWEEK(COALESCE(data_scarico, data_prenotazione)) != 6
    AND $base_where
    GROUP BY DATE(COALESCE(data_scarico, data_prenotazione))
) as tabella_medie";
$res_media = $conn->query($sql_media);
$media_mensile = number_format($res_media->fetch_assoc()['media'] ?? 0, 1);

// 3. Totale Assoluto
$res_totale = $conn->query("SELECT SUM(bancali) as totale 
FROM LOG_INSERT 
WHERE $base_where");
$totale_assoluto = $res_totale->fetch_assoc()['totale'] ?? 0;

// --- FUNZIONE PER OTTENERE O CREARE ID ---
function getOrCreateId($conn, $tabella, $colonna_nome, $valore) {
    $valore = strtoupper($conn->real_escape_string(trim($valore)));
    if (empty($valore)) return null;
    $result = $conn->query("SELECT ID FROM $tabella WHERE $colonna_nome = '$valore' LIMIT 1");
    if ($result->num_rows > 0) return $result->fetch_assoc()['ID'];
    $conn->query("INSERT INTO $tabella ($colonna_nome) VALUES ('$valore')");
    return $conn->insert_id;
}

// --- LOGICA DI ELIMINAZIONE ---
if (isset($_GET['delete_group'])) {
    $v = $conn->real_escape_string($_GET['v']);
    $s = $conn->real_escape_string($_GET['s']);
    $d = $conn->real_escape_string($_GET['d']);
    $conn->query("DELETE FROM LOG_INSERT WHERE id_vettore='$v' AND id_sede='$s' AND data_prenotazione='$d'");
    header("Location: dashboard.php"); exit;
}

// --- LOGICA DI SALVATAGGIO ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salva_prenotazione'])) {
    if (!empty($_POST['old_v'])) {
        $ov = $conn->real_escape_string($_POST['old_v']);
        $os = $conn->real_escape_string($_POST['old_s']);
        $od = $conn->real_escape_string($_POST['old_d']);
        $conn->query("DELETE FROM LOG_INSERT WHERE id_vettore='$ov' AND id_sede='$os' AND data_prenotazione='$od'");
    }
    
    $id_vettore = getOrCreateId($conn, 'VETTORE', 'nome_vettore', $_POST['vettore_nome']);
    $id_sede_inserimento = $is_admin && !empty($_POST['sede_id']) ? $conn->real_escape_string($_POST['sede_id']) : $_SESSION['id_sede'];
    $data_p     = $_POST['data_prenotazione'];
    
    $data_s = !empty($_POST['data_scarico']) ? "'" . $conn->real_escape_string($_POST['data_scarico']) . "'" : "NULL";
    $is_container = isset($_POST['is_container']) ? 1 : 0;
    
    // Nuovi campi
    $is_confermed = isset($_POST['is_confermed']) ? 1 : 0; 
    $is_rifiutato = isset($_POST['is_rifiutato']) ? 1 : 0;
    $note_rifiuto = $conn->real_escape_string($_POST['note_rifiuto'] ?? '');

    foreach ($_POST['mittente_nome'] as $index => $m_nome) {
        $id_mittente = getOrCreateId($conn, 'MITTENTE', 'nome_mittente', $m_nome);
        $bancali     = intval($_POST['bancali'][$index]);
        $conn->query("INSERT INTO LOG_INSERT (id_vettore, bancali, id_mittente, id_sede, data_prenotazione, data_scarico, is_container, is_confermed, is_rifiutato, note_rifiuto) 
                      VALUES ('$id_vettore', '$bancali', '$id_mittente', '$id_sede_inserimento', '$data_p', $data_s, '$is_container', '$is_confermed', '$is_rifiutato', '$note_rifiuto')");
    }
    header("Location: dashboard.php"); exit;
}

// --- RECUPERO DATI PER CALENDARIO ---
$eventi = [];

$sql = "SELECT V.nome_vettore, S.nome_sede, L.data_prenotazione, L.data_scarico, L.id_vettore, L.id_sede, L.is_container, L.is_confermed, L.is_rifiutato, L.note_rifiuto, SUM(L.bancali) as totale_bancali,
        COALESCE(L.data_scarico, L.data_prenotazione) as data_per_calendario,
        GROUP_CONCAT(CONCAT(M.nome_mittente, '|', L.bancali) SEPARATOR '||') as raw_data
        FROM LOG_INSERT L 
        JOIN VETTORE V ON L.id_vettore = V.ID 
        JOIN SEDE S ON L.id_sede = S.ID 
        JOIN MITTENTE M ON L.id_mittente = M.ID
        WHERE $alias_where
        GROUP BY L.id_vettore, L.id_sede, L.data_prenotazione, L.data_scarico, L.is_container, L.is_confermed, L.is_rifiutato, L.note_rifiuto";

$res = $conn->query($sql);
while($row = $res->fetch_assoc()) {
    $bgColor = $row['is_rifiutato'] ? '#fecaca' : ($row['is_confermed'] ? '#bbf7d0' : ($row['is_container'] ? '#e0d4f7' : '#dbeafe'));

    $eventi[] = [
        'title' => $row['nome_vettore'], 
        'start' => $row['data_per_calendario'], 
        'color' => $bgColor, 
        'textColor' => '#0f172a',
        'extendedProps' => [
            'id_v' => $row['id_vettore'], 
            'id_s' => $row['id_sede'], 
            'data_raw' => $row['data_prenotazione'],
            'data_scarico' => $row['data_scarico'],
            'vettore' => $row['nome_vettore'], 
            'sede' => $row['nome_sede'], 
            'raw_mittenti' => $row['raw_data'],
            'is_container' => $row['is_container'],
            'is_confermed' => $row['is_confermed'],
            'is_rifiutato' => $row['is_rifiutato'],
            'note_rifiuto' => $row['note_rifiuto']
        ]
    ];
}

// --- PREPARAZIONE TOTALI PER IL JS ---
$sql_totali = "SELECT COALESCE(data_scarico, data_prenotazione) as data, SUM(bancali) as totale_giornaliero
               FROM LOG_INSERT WHERE $base_where GROUP BY data";
$res_tot = $conn->query($sql_totali);
$totali_giorno = [];
while($t = $res_tot->fetch_assoc()) {
    $totali_giorno[$t['data']] = $t['totale_giornaliero'];
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendario Scarichi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="icon" href="img/logo.png" type="image/png">
    <link rel="stylesheet" href="css/dashboard.css">
</head>
<body>

<div class="container py-4">
    <div class="header-wrapper d-flex justify-content-between align-items-center mb-4">
        <div class="logo-container d-flex align-items-center">
            <img src="img/logo.png" alt="Logo" class="logo-img me-3" style="width: 50px;">
            <div class="brand-section">
                <h2 class="brand-title mb-0 fs-4 fw-bold">Calendario Scarichi <?php echo $is_admin ? "Admin" : htmlspecialchars($_SESSION['nome_sede']); ?></h2>
                <span class="brand-subtitle text-muted small">Bentornato, <?php echo htmlspecialchars($_SESSION['username']); ?></span>
            </div>
        </div>
        <div class="header-actions"> 
            <a href="?logout=1" class="btn btn-outline-danger btn-header shadow-sm me-2">Logout</a>
            <button class="btn btn-primary btn-header shadow-sm" onclick="apriNuovo()">
                <span class="btn-text-long">+ Nuova Prenotazione</span>
                <span class="btn-text-short">+</span>
            </button>
        </div>
    </div>
    
    <div class="filter-card">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <?php if ($is_admin): ?>
                <div class="col-md-3">
                    <label class="filter-label"><i class="bi bi-building"></i> Sede</label>
                    <select name="f_sede" class="form-select filter-select">
                        <?php 
                        $res_sedi = $conn->query("SELECT ID, nome_sede FROM SEDE ORDER BY nome_sede");
                        while($s = $res_sedi->fetch_assoc()) {
                            $selected = ($s['ID'] == $sede_corrente) ? 'selected' : '';
                            echo "<option value='{$s['ID']}' $selected>{$s['nome_sede']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="col-md-3">
                    <label class="filter-label"><i class="bi bi-truck"></i> Vettore</label>
                    <select name="f_vettore" class="form-select filter-select">
                        <option value="">Tutti i vettori</option>
                        <?php 
                        $res_vet = $conn->query("SELECT ID, nome_vettore FROM VETTORE ORDER BY nome_vettore");
                        while($v = $res_vet->fetch_assoc()) {
                            $selected = ($v['ID'] == $filtro_vettore) ? 'selected' : '';
                            echo "<option value='{$v['ID']}' $selected>{$v['nome_vettore']}</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="filter-label"><i class="bi bi-person-badge"></i> Mittente</label>
                    <select name="f_mittente" class="form-select filter-select">
                        <option value="">Tutti i mittenti</option>
                        <?php 
                        $res_mit = $conn->query("SELECT ID, nome_mittente FROM MITTENTE ORDER BY nome_mittente");
                        while($m = $res_mit->fetch_assoc()) {
                            $selected = ($m['ID'] == $filtro_mittente) ? 'selected' : '';
                            echo "<option value='{$m['ID']}' $selected>{$m['nome_mittente']}</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <div class="btn-filter-group d-flex gap-2">
                        <button type="submit" class="btn-filter-apply flex-grow-1">
                            <i class="bi bi-funnel-fill"></i> Filtra
                        </button>
                        <a href="dashboard.php" class="btn-filter-reset px-3" title="Resetta Filtri">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm" style="border-left: 5px solid #0d6efd !important;">
                <div class="card-body">
                    <h6 class="text-muted text-uppercase small fw-bold">Carico Odierno</h6>
                    <h2 class="fw-bold mb-0"><?php echo $totale_oggi; ?> <small class="fs-6 fw-normal text-muted">bancali</small></h2>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm" style="border-left: 5px solid #ffc107 !important;">
                <div class="card-body">
                    <h6 class="text-muted text-uppercase small fw-bold">Media Mensile (Lun-Gio)</h6>
                    <h2 class="fw-bold mb-0"><?php echo $media_mensile; ?> <small class="fs-6 fw-normal text-muted">avg/gg</small></h2>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm" style="border-left: 5px solid #198754 !important;">
                <div class="card-body">
                    <h6 class="text-muted text-uppercase small fw-bold">Totale Entrate</h6>
                    <h2 class="fw-bold mb-0"><?php echo $totale_assoluto; ?> <small class="fs-6 fw-normal text-muted">bancali</small></h2>
                </div>
            </div>
        </div>
    </div>

    <div id="calendar" class="bg-white p-3 rounded shadow-sm border"></div>
</div>

<div class="modal fade" id="modalPrenotazione" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" id="formPrenotazione" class="modal-content">
            <input type="hidden" name="old_v" id="old_v">
            <input type="hidden" name="old_s" id="old_s">
            <input type="hidden" name="old_d" id="old_d">
            <div class="modal-header bg-primary text-white" id="modalHeader">
                <h5 class="modal-title fw-bold">Dettaglio Scarico</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold small text-secondary">VETTORE</label>
                        <input type="text" name="vettore_nome" id="f_vettore" class="form-control" list="list-vettori" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold small text-secondary">SEDE DI APPARTENENZA</label>
                        <?php if ($is_admin): ?>
                            <select name="sede_id" id="f_sede_select" class="form-select">
                                <?php 
                                $sedi_modal = $conn->query("SELECT ID, nome_sede FROM SEDE ORDER BY nome_sede");
                                while($sm = $sedi_modal->fetch_assoc()) {
                                    $selected_m = ($sm['ID'] == $sede_corrente) ? 'selected' : '';
                                    echo "<option value='{$sm['ID']}' $selected_m>{$sm['nome_sede']}</option>";
                                }
                                ?>
                            </select>
                            <input type="hidden" id="f_sede" value="">
                        <?php else: ?>
                            <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($_SESSION['nome_sede'] ?? 'Sede non assegnata'); ?>" readonly>
                            <input type="hidden" name="sede_nome" id="f_sede" value="<?php echo htmlspecialchars($_SESSION['nome_sede'] ?? ''); ?>">
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label fw-bold small text-secondary">DATA PRENOTAZIONE</label>
                        <input type="date" name="data_prenotazione" id="f_data" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold small text-secondary">DATA SCARICO</label>
                        <input type="date" name="data_scarico" id="f_data_scarico" class="form-control">
                    </div>
                    
                    <div class="col-md-12">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="is_container" id="f_container" value="1">
                            <label class="form-check-label fw-bold text-primary" for="f_container">🚛 IL CARICO È UN CONTAINER?</label>
                        </div>
                    </div>
                    
                    <div class="col-md-6" id="wrapper_conferma">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="is_confermed" id="f_confermed" value="1">
                            <label class="form-check-label fw-bold text-success" for="f_confermed">✅ RICEVUTA CONFERMATA?</label>
                        </div>
                    </div>

                    <div class="col-md-6" id="wrapper_rifiutato">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="is_rifiutato" id="f_rifiutato" value="1">
                            <label class="form-check-label fw-bold text-danger" for="f_rifiutato">❌ CARICO RIFIUTATO?</label>
                        </div>
                    </div>

                    <div class="col-12 mt-2 d-none" id="wrapper_note">
                        <label class="form-label text-danger small fw-bold text-uppercase">Motivazione Rifiuto</label>
                        <textarea name="note_rifiuto" id="f_note_rifiuto" class="form-control border-danger" rows="2" placeholder="Specifica il motivo..."></textarea>
                    </div>
                    
                    <div class="col-12 mt-4 d-flex justify-content-between border-bottom pb-2">
                        <span class="fw-bold small text-uppercase text-secondary">Mittenti e Bancali</span>
                        <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="aggiungiRiga()">+ Aggiungi</button>
                    </div>
                    <div id="container-mittenti" class="col-12 mt-3"></div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" id="btnElimina" class="btn btn-outline-danger me-auto d-none" onclick="chiediConferma()">Elimina</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Chiudi</button>
                <button type="submit" name="salva_prenotazione" class="btn btn-primary px-4 fw-bold">Salva</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalConfermaElimina" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content text-center p-4">
            <h5 class="fw-bold">Sei sicuro?</h5>
            <p class="text-muted small">L'operazione è irreversibile.</p>
            <button type="button" class="btn btn-danger mb-2 fw-bold" onclick="eseguiEliminazione()">Elimina tutto</button>
            <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Annulla</button>
        </div>
    </div>
</div>

<footer>
    <div class="container">
        <div class="footer-container">
            <div class="copyright-text">&copy; <?php echo date("Y"); ?> &bull; Sviluppato da Caianiello Francesco</div>
            <div class="footer-links">
                <a href="https://linkedin.com/in/francesco-caianiello-065525197/" target="_blank" class="footer-link">
                    <svg viewBox="0 0 16 16" fill="currentColor"><path d="M0 1.146C0 .513.526 0 1.175 0h13.65C15.474 0 16 .513 16 1.146v13.708c0 .633-.526 1.146-1.175 1.146H1.175C.526 16 0 15.487 0 14.854zm4.943 12.248V6.169H2.542v7.225zm-1.2-8.212c.837 0 1.358-.554 1.358-1.248-.015-.709-.52-1.248-1.342-1.248S2.4 3.226 2.4 3.934c0 .694.521 1.248 1.327 1.248zm4.908 8.212V9.359c0-.216.016-.432.08-.586.173-.431.568-.878 1.232-.878.869 0 1.216.662 1.216 1.634v3.865h2.401V9.25c0-2.22-1.184-3.252-2.764-3.252-1.274 0-1.845.7-2.165 1.193v.025h-.016l.016-.025V6.169h-2.4c.03.678 0 7.225 0 7.225z"/></svg>
                    LinkedIn
                </a>
                <a href="https://github.com/kekkocaia20" target="_blank" class="footer-link">
                    <svg viewBox="0 0 16 16" fill="currentColor"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8"/></svg>
                    GitHub
                </a>
            </div>
        </div>
    </div>
</footer>

<datalist id="list-vettori"><?php $r=$conn->query("SELECT nome_vettore FROM VETTORE"); while($v=$r->fetch_row()) echo "<option value='".htmlspecialchars($v[0])."'>"; ?></datalist>
<datalist id="list-sedi"><?php $r=$conn->query("SELECT nome_sede FROM SEDE"); while($s=$r->fetch_row()) echo "<option value='".htmlspecialchars($s[0])."'>"; ?></datalist>
<datalist id="list-mittenti"><?php $r=$conn->query("SELECT nome_mittente FROM MITTENTE"); while($m=$r->fetch_row()) echo "<option value='".htmlspecialchars($m[0])."'>"; ?></datalist>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<script src="js/dashboard.js"></script>
<script>
    window.appData = {
        totaliGiorno: <?php echo json_encode($totali_giorno); ?>,
        eventi: <?php echo json_encode($eventi); ?>
    };
    window.appConfig = {
        nomeSede: "<?php echo htmlspecialchars($_SESSION['nome_sede'], ENT_QUOTES); ?>"
    };
</script>
</body>
</html>