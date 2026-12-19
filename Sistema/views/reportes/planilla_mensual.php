<?php
require_once __DIR__ . '/../../config/config.php';

requireRoles(['administrador', 'recepcionista']);

$page_title = 'Planilla Mensual — Formulario N°6';

$mes  = isset($_GET['mes'])  ? (int)$_GET['mes']  : date('n');
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : date('Y');
if ($mes < 1 || $mes > 12) $mes = date('n');
if ($anio < 2020 || $anio > 2050) $anio = date('Y');

$meses_es = ['','Enero','Febrero','Marzo','Abril','Mayo','Junio',
             'Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$nombre_mes = $meses_es[$mes];
$fecha_inicio = sprintf('%04d-%02d-01', $anio, $mes);
$ultimo_dia   = (int)date('t', strtotime($fecha_inicio));
$fecha_fin    = sprintf('%04d-%02d-%02d', $anio, $mes, $ultimo_dia);
$conn = getConnection();

/* ── Países en el orden exacto de las columnas de la imagen ── */
$paises = [
    'Bolivia','Argentina','Brasil','Colombia','Chile','Ecuador',
    'Paraguay','Peru','Uruguay','Venezuela','Mexico','Otros America',
    'Canada','EEUU','Alemania','España','Francia','Inglaterra',
    'Italia','Suiza','Holanda','Otros Europa','Japon','Israel',
    'Otros Asia','Oceania','Africa'
];

/* ── Nombres exactos de encabezado tal como se ve en la imagen ── */
$paises_headers = [
    'Bolivia'      => 'Bolivia',
    'Argentina'    => 'Argentina',
    'Brasil'       => 'Brasil',
    'Colombia'     => 'Colombia',
    'Chile'        => 'Chile',
    'Ecuador'      => 'Ecuador',
    'Paraguay'     => 'Paraguay',
    'Peru'         => 'Peru',
    'Uruguay'      => 'Uruguay',
    'Venezuela'    => 'Venezuela',
    'Mexico'       => 'Mexico',
    'Otros America'=> 'Otros Ameri',
    'Canada'       => 'Canada',
    'EEUU'         => 'EEUU',
    'Alemania'     => 'Alemania',
    'España'       => 'España',
    'Francia'      => 'Francia',
    'Inglaterra'   => 'Inglaterra',
    'Italia'       => 'Italia',
    'Suiza'        => 'Suiza',
    'Holanda'      => 'Holanda',
    'Otros Europa' => 'Otros Europ',
    'Japon'        => 'Japon',
    'Israel'       => 'Israel',
    'Otros Asia'   => 'Otros Asia',
    'Oceania'      => 'Oceania',
    'Africa'       => 'Africa'
];

/* ── Normalización de BD a columna ── */
$pm = [
    'bolivia'=>'Bolivia','boliviano'=>'Bolivia','boliviana'=>'Bolivia',
    'argentina'=>'Argentina','argentino'=>'Argentina','argentina'=>'Argentina',
    'brasil'=>'Brasil','brazil'=>'Brasil','brasileño'=>'Brasil','brasilera'=>'Brasil',
    'colombia'=>'Colombia','colombiano'=>'Colombia',
    'chile'=>'Chile','chileno'=>'Chile','chilena'=>'Chile',
    'ecuador'=>'Ecuador','ecuatoriano'=>'Ecuador',
    'paraguay'=>'Paraguay','paraguayo'=>'Paraguay',
    'peru'=>'Peru','perú'=>'Peru','peruano'=>'Peru','peruana'=>'Peru',
    'uruguay'=>'Uruguay','uruguayo'=>'Uruguay',
    'venezuela'=>'Venezuela','venezolano'=>'Venezuela',
    'mexico'=>'Mexico','méxico'=>'Mexico','mexicano'=>'Mexico',
    'otros america'=>'Otros America','otros am'=>'Otros America',
    'canada'=>'Canada','canadá'=>'Canada','canadiense'=>'Canada',
    'eeuu'=>'EEUU','estados unidos'=>'EEUU','usa'=>'EEUU',
    'norteamericano'=>'EEUU','norteamericana'=>'EEUU',
    'alemania'=>'Alemania','alemán'=>'Alemania','alemana'=>'Alemania',
    'españa'=>'España','espana'=>'España','español'=>'España','española'=>'España',
    'francia'=>'Francia','francés'=>'Francia','francesa'=>'Francia',
    'inglaterra'=>'Inglaterra','reino unido'=>'Inglaterra','britanico'=>'Inglaterra',
    'italia'=>'Italia','italiano'=>'Italia','italiana'=>'Italia',
    'suiza'=>'Suiza','suizo'=>'Suiza',
    'holanda'=>'Holanda','países bajos'=>'Holanda','holandes'=>'Holanda',
    'otros europa'=>'Otros Europa',
    'japon'=>'Japon','japón'=>'Japon','japones'=>'Japon','japonesa'=>'Japon',
    'israel'=>'Israel','israeli'=>'Israel','israelí'=>'Israel',
    'otros asia'=>'Otros Asia',
    'oceania'=>'Oceania','oceanía'=>'Oceania','australia'=>'Oceania','australiano'=>'Oceania',
    'nueva zelanda'=>'Oceania',
    'africa'=>'Africa','áfrica'=>'Africa','africano'=>'Africa',
];

function getNacCol($nac, $pm) {
    $nl = strtolower(trim($nac));
    if (isset($pm[$nl])) return $pm[$nl];
    foreach ($pm as $k => $v) if (strpos($nl, $k) !== false) return $v;
    if (preg_match('/americ|caribe|cuba|dominican|jamaic|haiti|trinidad|bahama|barbad/i',$nl)) return 'Otros America';
    if (preg_match('/europ|suec|norue|finlandi|dinamar|belgi|austria|portugal|grecia|hungri|polon|rumania|chec|slovac|croac|serbia|bulgari|lituani|letoni|estoni/i',$nl)) return 'Otros Europa';
    if (preg_match('/asia|chin|korea|coreano|tailand|vietnam|filipin|indonesi|malasi|india|paquist|banglad|sri lanka|nepal|myanmar|camboya/i',$nl)) return 'Otros Asia';
    if (preg_match('/oceani|fiji|samoa|tonga|papua/i',$nl)) return 'Oceania';
    if (preg_match('/afric|nigeria|kenia|etiopi|egipto|marruecos|sudafrica|ghana|senegal|tanzania/i',$nl)) return 'Africa';
    return 'Otros America';
}

$D = []; $HAB_SET = []; $PER = [];
for ($d = 1; $d <= 31; $d++) {
    $D[$d] = [];
    foreach ($paises as $p) $D[$d][$p] = ['I'=>0,'P'=>0];
    $HAB_SET[$d] = []; $PER[$d] = 0;
}

$sql = "SELECT ro.habitacion_id, ro.fecha_ingreso, ro.fecha_salida_estimada, h.nacionalidad
        FROM registro_ocupacion ro
        INNER JOIN huespedes h ON ro.huesped_id = h.id
        WHERE (ro.fecha_ingreso BETWEEN :i1 AND :f1
               OR ro.fecha_salida_estimada BETWEEN :i2 AND :f2
               OR (ro.fecha_ingreso <= :i3 AND ro.fecha_salida_estimada >= :f3))";
$stmt = $conn->prepare($sql);
$stmt->execute([':i1'=>$fecha_inicio,':f1'=>$fecha_fin,
                ':i2'=>$fecha_inicio,':f2'=>$fecha_fin,
                ':i3'=>$fecha_inicio,':f3'=>$fecha_fin]);
$ocupaciones = $stmt->fetchAll();

foreach ($ocupaciones as $ocu) {
    $fi = substr($ocu['fecha_ingreso'], 0, 10);
    $fs = substr($ocu['fecha_salida_estimada'], 0, 10);
    $col = getNacCol($ocu['nacionalidad'], $pm);
    for ($d = 1; $d <= $ultimo_dia; $d++) {
        $fa = sprintf('%04d-%02d-%02d', $anio, $mes, $d);
        if ($fi === $fa) {
            $D[$d][$col]['I']++;
            $HAB_SET[$d][$ocu['habitacion_id']] = true;
            $PER[$d]++;
        } elseif ($fa > $fi && $fa < $fs) {
            $D[$d][$col]['P']++;
            $HAB_SET[$d][$ocu['habitacion_id']] = true;
            $PER[$d]++;
        }
    }
}

/* ── Totales calculados en servidor ── */
$tot_i = []; $tot_p = [];
foreach ($paises as $p) { $tot_i[$p] = 0; $tot_p[$p] = 0; }
for ($d = 1; $d <= 31; $d++) {
    foreach ($paises as $p) {
        $tot_i[$p] += $D[$d][$p]['I'];
        $tot_p[$p] += $D[$d][$p]['P'];
    }
}

$bol_i = $tot_i['Bolivia'];
$bol_p = $tot_p['Bolivia'];
$ext_i = 0; $ext_p = 0;
foreach ($paises as $p) {
    if ($p !== 'Bolivia') {
        $ext_i += $tot_i[$p];
        $ext_p += $tot_p[$p];
    }
}

$tot_hab_noche = 0;
$tot_per_ocup = 0;
for ($d = 1; $d <= 31; $d++) {
    $tot_hab_noche += ($d <= $ultimo_dia) ? count($HAB_SET[$d]) : 0;
    $tot_per_ocup += ($d <= $ultimo_dia) ? $PER[$d] : 0;
}

/* ── Tipos de habitaciones ── */
$stmt2 = $conn->query("SELECT tipo, COUNT(*) as cnt FROM habitaciones GROUP BY tipo ORDER BY tipo");
$tipos_raw = $stmt2->fetchAll();
$tipo_map = [];
foreach ($tipos_raw as $r) $tipo_map[strtolower($r['tipo'])] = (int)$r['cnt'];

function getTipo($tipo_map, ...$keys) {
    foreach ($keys as $k) if (isset($tipo_map[strtolower($k)])) return $tipo_map[strtolower($k)];
    return 0;
}
$cnt_simple    = getTipo($tipo_map,'Simple','Individual','Sencilla','Simple') ?: 4;
$cnt_doble     = getTipo($tipo_map,'Doble') ?: 5;
$cnt_triple    = getTipo($tipo_map,'Triple') ?: 3;
$cnt_matrimon  = getTipo($tipo_map,'Matrimonial') ?: 4;
$cnt_familiar  = getTipo($tipo_map,'Familiar') ?: 1;
$cnt_suite     = getTipo($tipo_map,'Suite') ?: 2;
$cnt_cuadruple = getTipo($tipo_map,'Cuádruple','Cuadruple');
$total_hab_num = array_sum(array_column($tipos_raw,'cnt')) ?: 19;
$total_plazas  = 38;

include __DIR__ . '/../../includes/header.php';
?>
<style>
/* ═══ PRINT CONFIG: OFICIO APAISADO (14in x 8.5in), 2 PÁGINAS EXACTAS ═══ */
@media print {
    .no-print,
    header,
    nav,
    footer,
    aside,
    .sidebar,
    #mobile-menu {
        display: none !important;
    }

    html, body {
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        font-family: Arial, sans-serif !important;
        width: 100% !important;
        height: auto !important;
    }

    /* Resetear contenedores del layout de header.php para que no oculten ni encierren la planilla */
    .hc-content,
    .hc-content > div {
        margin: 0 !important;
        padding: 0 !important;
        max-width: none !important;
        width: 100% !important;
        display: block !important;
    }

    .f6-screen-container {
        display: block !important;
        padding: 0 !important;
        margin: 0 !important;
        background: #fff !important;
        width: 100% !important;
    }

    @page {
        size: 14in 8.5in;   /* Oficio / Legal Apaisado */
        margin: 0.20in 0.25in;
    }

    .f6-page {
        display: block !important;
        width: 100% !important;
        height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        box-shadow: none !important;
        background: #fff !important;
        box-sizing: border-box !important;
    }

    .f6-page-1 {
        page-break-after: always !important;
        break-after: page !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }

    .f6-page-2 {
        page-break-after: auto !important;
        break-after: auto !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
    }

    * {
        print-color-adjust: exact !important;
        -webkit-print-color-adjust: exact !important;
    }
}

/* ═══ VISTA EN PANTALLA ═══ */
@media screen {
    .f6-screen-container {
        background: #52525b;
        padding: 24px 10px;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 32px;
        overflow-x: auto;
    }
    .f6-page {
        background: white;
        width: 13.5in;
        padding: 0.20in 0.25in;
        box-shadow: 0 12px 30px rgba(0,0,0,0.4);
        box-sizing: border-box;
    }
}

/* ═══ TIPOGRAFÍA Y TABLAS IDÉNTICAS AL EXCEL ═══ */
.f6-page {
    font-family: Arial, sans-serif;
    color: #000;
}

.f6-page table {
    border-collapse: collapse;
}

.f6-page td, .f6-page th {
    border: 0.5pt solid #000;
    padding: 0 2px;
    text-align: center;
    vertical-align: middle;
    font-weight: normal;
    color: #000;
}

/* ── HOJA 1: COMPACTA, PROPORCIONADA, OCUPANDO CASI TODA LA HOJA OFICIO ── */
.f6-abc-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 6px;
}

.table-nat-exact {
    width: 100%;
    table-layout: fixed;
    border: 1pt solid #000;
}
.table-nat-exact th.th-pais {
    font-size: 5.5px;
    height: 15px;
    padding: 1px 0;
    overflow: hidden;
    white-space: nowrap;
}
.table-nat-exact th.th-sub-ip {
    font-size: 6px;
    height: 13px;
    padding: 0;
}
.table-nat-exact td {
    font-size: 7px;
    height: 15px;
    padding: 0 1px;
}

/* ── HOJA 2: OCUPA TODO EL ALTO, BORDES 100% SIMÉTRICOS ── */
.f6-h2-layout {
    display: flex;
    justify-content: flex-start;
    align-items: flex-start;
    gap: 48px;
}

.table-ocup-exact {
    width: 290px;
    table-layout: fixed;
    border-collapse: collapse;
    border: 1.5pt solid #000 !important;
    background: #fff;
}
.table-ocup-exact th,
.table-ocup-exact td {
    border: 0.5pt solid #000;
    font-size: 8px;
    padding: 0 4px;
}
.table-ocup-exact th {
    padding: 3px 3px;
    font-weight: normal;
}
.table-ocup-exact td {
    height: 16.5px;
}
.table-ocup-exact td.num-right {
    text-align: right;
    padding-right: 5px;
}
</style>

<!-- ─── CONTROLES SUPERIORES (NO IMPRIMEN) ─── -->
<div class="no-print mb-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-4">
        <div>
            <h1 class="text-2xl md:text-3xl font-bold text-noir dark:text-white flex items-center gap-2">
                <i class="fas fa-file-excel text-green-600"></i> Planilla Mensual — Formulario N°6
            </h1>
            <p class="text-sm text-gray-500">
                Formato oficial de solo lectura idéntico al Excel, en 2 Hojas tamaño Oficio Apaisado.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?php echo BASE_PATH; ?>/index.php" class="px-4 py-2 border border-gray-300 dark:border-gray-700 rounded-lg text-gray-700 dark:text-gray-300 text-sm font-medium hover:bg-gray-50 dark:hover:bg-gray-800">
                ← Volver
            </a>
            <button onclick="window.print()" class="px-6 py-2 bg-green-700 hover:bg-green-800 text-white rounded-lg text-sm font-medium shadow flex items-center gap-2">
                <i class="fas fa-print"></i> Imprimir 2 Hojas (Oficio)
            </button>
        </div>
    </div>

    <!-- Filtro Mes / Año -->
    <div class="bg-white dark:bg-gray-900 rounded-xl p-4 border border-gray-200 dark:border-gray-800">
        <form method="GET" class="flex flex-wrap gap-4 items-end">
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Mes:</label>
                <select name="mes" class="px-3 py-1.5 border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white text-sm">
                    <?php for($m=1;$m<=12;$m++): ?>
                        <option value="<?=$m?>" <?=$m==$mes?'selected':''?>><?=$meses_es[$m]?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Año:</label>
                <select name="anio" class="px-3 py-1.5 border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white text-sm">
                    <?php for($a=date('Y');$a>=2020;$a--): ?>
                        <option value="<?=$a?>" <?=$a==$anio?'selected':''?>><?=$a?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <button type="submit" class="px-5 py-1.5 bg-noir dark:bg-gray-800 text-white rounded-lg text-sm font-medium hover:bg-gray-800">
                Generar Planilla
            </button>
        </form>
    </div>
</div>

<div class="f6-screen-container">

    <!-- ═══════════════════════════════════════════════════════════════════════
         HOJA 1 DE 2: FORMULARIO N°6 — REGISTRO POR NACIONALIDADES
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="f6-page f6-page-1">
        
        <!-- ENCABEZADO SUPERIOR -->
        <table style="width:100%; border:none; margin-bottom:2px;">
            <tr style="border:none;">
                <td style="border:none; width:30%; text-align:left; font-size:8px; vertical-align:bottom; padding-bottom:2px;">
                    VICEMINISTERIO DE TURISMO
                </td>
                <td style="border:none; width:40%; text-align:center; font-size:8.5px; vertical-align:top; line-height:1.25;">
                    <strong>ESTADÍSTICAS HOTELERAS</strong><br>
                    <strong>FORMULARIO N°6</strong>
                </td>
                <td style="border:none; width:30%; text-align:right; font-size:8px; vertical-align:top; line-height:1.25;">
                    GOBIERNO AUTÓNOMO DE CHUQUISACA<br>
                    DIRECCIÓN DE TURISMO
                </td>
            </tr>
        </table>

        <!-- BLOQUE CENTRAL: SECCIONES A | B | C (COMPACTAS COMO EN LA IMAGEN 2) -->
        <div class="f6-abc-row">
            
            <!-- SECCIÓN A -->
            <div style="display:flex; align-items:flex-start;">
                <span style="font-weight:bold; font-size:9px; margin-right:5px; margin-top:2px;">A</span>
                <table style="width:240px;">
                    <tr>
                        <td style="font-size:7px; width:35px; text-align:left; padding-left:4px;">Mes</td>
                        <td style="font-size:7px; text-align:center; width:75px;"><?=$nombre_mes?></td>
                        <td style="font-size:7px; width:35px; text-align:center;">Año</td>
                        <td style="font-size:7px; text-align:center;"><?=$anio?></td>
                    </tr>
                    <tr>
                        <td colspan="2" style="font-size:7px; text-align:left; padding-left:4px;">Ciudad o Localidad</td>
                        <td colspan="2" style="font-size:7px; text-align:center;">SUCRE</td>
                    </tr>
                    <tr>
                        <td colspan="2" style="font-size:7px; text-align:left; padding-left:4px;">Establecimiento:</td>
                        <td colspan="2" style="font-size:7px; text-align:center;">SISTEMA HOTEL</td>
                    </tr>
                    <tr>
                        <td colspan="2" style="font-size:7px; text-align:left; padding-left:4px;">Categoria:</td>
                        <td colspan="2" style="font-size:7px; text-align:center;">3 Estrellas</td>
                    </tr>
                    <tr>
                        <td style="font-size:7px; text-align:left; padding-left:4px;">Dirección</td>
                        <td colspan="3" style="font-size:7px; text-align:center;">Av. Ostria Gutierrez #106</td>
                    </tr>
                </table>
            </div>

            <!-- SECCIÓN B -->
            <div style="display:flex; align-items:flex-start; margin-top:26px;">
                <span style="font-weight:bold; font-size:9px; margin-right:5px; margin-top:2px;">B</span>
                <table style="width:165px;">
                    <tr>
                        <td style="font-size:7px; text-align:left; padding-left:4px;">Empleados Permanentes</td>
                        <td style="font-size:7px; width:26px;">0</td>
                    </tr>
                    <tr>
                        <td style="font-size:7px; text-align:left; padding-left:4px;">Empleados Eventuales</td>
                        <td style="font-size:7px;">0</td>
                    </tr>
                    <tr>
                        <td style="font-size:7px; text-align:left; padding-left:4px;">Total Numero Empleados</td>
                        <td style="font-size:7px;">0</td>
                    </tr>
                </table>
            </div>

            <!-- SECCIÓN C -->
            <div style="display:flex; align-items:flex-start;">
                <span style="font-weight:bold; font-size:9px; margin-right:5px; margin-top:12px;">C</span>
                <div>
                    <div style="display:flex; align-items:flex-end;">
                        <table style="width:125px;">
                            <tr>
                                <td style="font-size:7px; text-align:left; padding-left:4px;">Hab. Matrimonial</td>
                                <td style="font-size:7px; width:24px;"><?=$cnt_matrimon?></td>
                            </tr>
                            <tr>
                                <td style="font-size:7px; text-align:left; padding-left:4px;">Hab. Simples</td>
                                <td style="font-size:7px;"><?=$cnt_simple?></td>
                            </tr>
                            <tr>
                                <td style="font-size:7px; text-align:left; padding-left:4px;">Hab. Dobles</td>
                                <td style="font-size:7px;"><?=$cnt_doble?></td>
                            </tr>
                            <tr>
                                <td style="font-size:7px; text-align:left; padding-left:4px;">Hab. Triples</td>
                                <td style="font-size:7px;"><?=$cnt_triple?></td>
                            </tr>
                        </table>
                        <div style="margin-left:10px;">
                            <div style="font-size:6.5px; text-align:left; padding-left:4px; margin-bottom:1px;">otros</div>
                            <table style="width:125px;">
                                <tr>
                                    <td style="font-size:7px; text-align:left; padding-left:4px;">Hab.Familiar</td>
                                    <td style="font-size:7px; width:24px;"><?=$cnt_familiar?></td>
                                </tr>
                                <tr>
                                    <td style="font-size:7px; text-align:left; padding-left:4px;">Hab.Suit</td>
                                    <td style="font-size:7px;"><?=$cnt_suite?></td>
                                </tr>
                                <tr>
                                    <td style="font-size:7px; text-align:left; padding-left:4px;">Hab.Cuadruple</td>
                                    <td style="font-size:7px;"><?=$cnt_cuadruple > 0 ? $cnt_cuadruple : ''?></td>
                                </tr>
                                <tr>
                                    <td style="font-size:7px; text-align:left; padding-left:4px;">Hab.</td>
                                    <td style="font-size:7px;"></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    <!-- Totales Hab y Plazas debajo de C -->
                    <table style="width:175px; margin-top:4px; margin-left:38px;">
                        <tr>
                            <td style="font-size:7px; text-align:left; padding-left:4px;">Total de N° de Hab.</td>
                            <td style="font-size:7px; width:34px;"><?=$total_hab_num?></td>
                        </tr>
                        <tr>
                            <td style="font-size:7px; text-align:left; padding-left:4px;">Total de N° de Plazas.</td>
                            <td style="font-size:7px;"><?=$total_plazas?></td>
                        </tr>
                    </table>
                </div>
            </div>

        </div>

        <!-- TABLA COMPLETA DE NACIONALIDADES (DÍAS 1 AL 31) -->
        <table class="table-nat-exact">
            <colgroup>
                <col style="width:2.8%;">
                <?php foreach($paises as $p): ?>
                <col style="width:1.8%;"><col style="width:1.8%;">
                <?php endforeach; ?>
            </colgroup>
            <thead>
                <tr>
                    <th style="font-size:5.5px; height:15px;">Nacional</th>
                    <?php foreach($paises as $p): ?>
                    <th colspan="2" class="th-pais"><?=$paises_headers[$p]?></th>
                    <?php endforeach; ?>
                </tr>
                <tr>
                    <th style="font-size:6px; height:13px;">Dias</th>
                    <?php foreach($paises as $p): ?>
                    <th class="th-sub-ip">I</th>
                    <th class="th-sub-ip">P</th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php for($d=1; $d<=31; $d++): ?>
                <tr>
                    <td style="font-size:6.5px;"><?=$d?></td>
                    <?php foreach($paises as $p):
                        $vi = ($d <= $ultimo_dia) ? $D[$d][$p]['I'] : 0;
                        $vp = ($d <= $ultimo_dia) ? $D[$d][$p]['P'] : 0;
                        if ($p === 'Bolivia') {
                            $txt_i = $vi;
                            $txt_p = $vp;
                        } else {
                            $txt_i = $vi > 0 ? $vi : '';
                            $txt_p = $vp > 0 ? $vp : '';
                        }
                    ?>
                    <td><?=$txt_i?></td>
                    <td><?=$txt_p?></td>
                    <?php endforeach; ?>
                </tr>
                <?php endfor; ?>
                <!-- TOTALES -->
                <tr>
                    <td style="font-size:6px;">Totales</td>
                    <?php foreach($paises as $p): ?>
                    <td><?=$tot_i[$p]?></td>
                    <td><?=$tot_p[$p]?></td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>

        <div style="font-size:6.5px; margin-top:3px; text-align:left;">
            Referencias:
        </div>

        <!-- PIE DE HOJA 1: NOTA, FIRMAS Y CUADRO RESUMEN -->
        <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-top:6px;">
            <div style="font-size:6.5px; text-align:left; width:260px; line-height:1.3;">
                NOTA : ESTE FORMULARIO DEBE SER PRESENTADO A LA<br>
                DIRECCIÓN DE ÁREA DE TURISMO HASTA EL DIA<br>
                8 DEL MES SIGUIENTE
            </div>

            <div style="font-size:6.5px; text-align:center; width:140px; padding-bottom:4px;">
                SELLO ESTABLECIMIENTO
            </div>

            <div style="font-size:6.5px; text-align:center; width:140px; line-height:1.4;">
                PERSONAL RESPONSABLE<br>
                NOMBRE
            </div>

            <div style="font-size:6.5px; text-align:center; width:150px; padding-bottom:4px;">
                FECHA DE RECEPCION Y SELLO
            </div>

            <!-- CUADRO RESUMEN -->
            <table style="width:165px;">
                <tr>
                    <td style="font-size:6.5px;">Resumen</td>
                    <td style="font-size:6.5px;">Pais</td>
                    <td style="font-size:6.5px;">Extr.</td>
                    <td style="font-size:6.5px;">Total</td>
                </tr>
                <tr>
                    <td style="font-size:6.5px; text-align:left; padding-left:4px;">Ingreso</td>
                    <td style="font-size:6.5px;"><?=$bol_i?></td>
                    <td style="font-size:6.5px;"><?=$ext_i?></td>
                    <td style="font-size:6.5px;"><?=$bol_i+$ext_i?></td>
                </tr>
                <tr>
                    <td style="font-size:6.5px; text-align:left; padding-left:4px;">Permanencia</td>
                    <td style="font-size:6.5px;"><?=$bol_p?></td>
                    <td style="font-size:6.5px;"><?=$ext_p?></td>
                    <td style="font-size:6.5px;"><?=$bol_p+$ext_p?></td>
                </tr>
                <tr>
                    <td style="font-size:6.5px; text-align:left; padding-left:4px;">Total</td>
                    <td style="font-size:6.5px;"><?=$bol_i+$bol_p?></td>
                    <td style="font-size:6.5px;"><?=$ext_i+$ext_p?></td>
                    <td style="font-size:6.5px;"><?=$bol_i+$bol_p+$ext_i+$ext_p?></td>
                </tr>
            </table>
        </div>

    </div>


    <!-- ═══════════════════════════════════════════════════════════════════════
         HOJA 2 DE 2: OCUPACIÓN HOTELERA E INSTRUCCIONES (IDÉNTICA A LA IMAGEN 1)
         ═══════════════════════════════════════════════════════════════════════ -->
    <div class="f6-page f6-page-2">
        <div class="f6-h2-layout">
            
            <!-- COLUMNA IZQUIERDA: TABLA ÚNICA CON BORDE EXTERIOR SIMÉTRICO -->
            <div>
                <table class="table-ocup-exact">
                    <colgroup>
                        <col style="width:44px;">
                        <col style="width:123px;">
                        <col style="width:123px;">
                    </colgroup>
                    <tr>
                        <td colspan="3" style="font-size:8.5px; padding:3px 5px; text-align:left;">
                            <strong>OCUPACIÓN HOTELERA</strong>
                        </td>
                    </tr>
                    <tr>
                        <th>Día</th>
                        <th>Habitaciones<br>ocupadas por<br>noche</th>
                        <th>Número de<br>Personas que<br>la Ocuparon</th>
                    </tr>
                    <?php for($d=1; $d<=31; $d++):
                        $vh = ($d <= $ultimo_dia) ? count($HAB_SET[$d]) : 0;
                        $vp = ($d <= $ultimo_dia) ? $PER[$d] : 0;
                    ?>
                    <tr>
                        <td><?=$d?></td>
                        <td class="num-right"><?=$vh?></td>
                        <td class="num-right"><?=$vp?></td>
                    </tr>
                    <?php endfor; ?>
                    <tr>
                        <td style="font-size:7.5px;">Totales</td>
                        <td class="num-right"><?=$tot_hab_noche?></td>
                        <td class="num-right"><?=$tot_per_ocup?></td>
                    </tr>
                    <tr>
                        <td colspan="3" style="padding:4px 5px; font-size:6.5px; text-align:left; line-height:1.3; height:auto;">
                            HABITACIONES OCUPADAS POR NOCHE: Anotar cada dia del mes las
                            habitaciones que efectivamente han sido ocupadas por los
                            pasajeros<br>
                            NÚMERO DE PERSONAS QUE LAS OCUPARON: Anotar
                            cada dia del mes el total que ocuparon las habitaciones.
                        </td>
                    </tr>
                </table>
            </div>

            <!-- COLUMNA DERECHA: INSTRUCCIONES COMPLETAS (TEXTO EXACTO DE LA IMAGEN 1) -->
            <div style="width:570px; text-align:left; font-size:8px; line-height:1.55; padding-top:4px;">
                <div style="font-size:9.5px; font-weight:bold; text-align:center; margin-bottom:22px;">
                    INSTRUCCIONES
                </div>

                <p style="margin-bottom:14px;">
                    El presente formulario de ESTADÍSTICAS HOTELERAS, persigue fines exclusivamente estadísticos
                </p>

                <p style="margin-bottom:16px;">
                    Los resultados se publicaran en forma global de manera que no podran ser identificadas<br>
                    las informaciones de ningun establecimineto.<br>
                    El formulario Nº6 ha sido diseñado en forma muy sencilla, por tanto :<br>
                    *El Hotelero no tiene nesecidad de elaborar ninguna otra informacion adicional<br>
                    * Los datos que se consignaran son los que habitualmente se conocen .
                </p>

                <div style="font-weight:bold; margin-bottom:10px;">
                    LA LABOR DEL HOTELERO SE LIMITA A:
                </div>

                <p style="margin-bottom:16px;">
                    Anotar en forma manuscrita o digital en cada formulario .<br>
                    <strong>A:</strong> Mes - Año - Ciudad - Nombre del establecimiento - Direccion - Categoria.<br>
                    <strong>B:</strong> Numero de empleados fijos y eventuales durante el mes.<br>
                    <strong>C:</strong> Capacidad del establecimiento : Anotar el número de habitaciones y total de camas que dispone el establecimiento durante el mes de referencia
                </p>

                <div style="font-weight:bold; margin-bottom:10px;">
                    REGISTRAR CADA DIA POR NACIONALIDAD:
                </div>

                <p style="margin-bottom:18px;">
                    <strong>I:</strong> El número de personas que ingresan ( Entrada ) al establecimiento<br>
                    <strong>P:</strong> El número de personas que permanecen (Pernoctación) en el establecimiento.
                </p>

                <p style="margin-bottom:18px;">
                    Una vez registrado el formulario N°6, un ejemplar quedara en poder del hotelero y el<br>
                    original sera enviado a la REPRESENTACION REGIONAL DEL VICEMINISTERIO<br>
                    DEL TURISMO antes del 8 del mes siguiente.
                </p>

                <p style="margin-top:16px;">
                    <strong>NOTA:</strong> Para asegurar una adecuada información del presente<br>
                    Formulario N°6, los establecimientos deberan registrar los datos dia a dia durante<br>
                    el mes .
                </p>
            </div>

        </div>
    </div>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
