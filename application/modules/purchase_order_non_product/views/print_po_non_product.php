<?php
// Cetakan PO Non Product (format mengikuti purchase_order/print_po)
if (!function_exists('fmt')) {
    function fmt($n)
    {
        return number_format((float)$n, 0, ',', '.');
    }
}
if (!function_exists('fmt2')) {
    function fmt2($n)
    {
        return number_format((float)$n, 2, ',', '.');
    }
}
if (!function_exists('idDate')) {
    function idDate($d)
    {
        return ($d && $d != '0000-00-00') ? date('d M Y', strtotime($d)) : '';
    }
}

$header        = isset($header) ? $header : (object)[];
if (is_array($header)) {
    $header = $header[0] ?? (object)[];
}
$rows          = isset($detail) ? $detail : [];
$data_supplier = isset($data_supplier) && $data_supplier ? $data_supplier : (object)[];
$no_pr         = isset($no_pr) ? $no_pr : '';
$nm_depart     = isset($nm_depart) ? $nm_depart : '';

$poNumber = $header->no_surat ?? ($header->no_po ?? '');
$poDate   = $header->tanggal ?? null;
$terms    = $header->top ?? ($header->term ?? '');
$currency = strtoupper($header->matauang ?? '');
$rate     = $header->rate ?? '';

$vendorName    = $data_supplier->nama ?? ($header->nm_supp ?? '');
$vendorAddress = trim($data_supplier->address ?? ($header->alamat ?? ''));
$vendorTaxable = (!empty($header->total_ppn) && (float)$header->total_ppn > 0) ? 'Yes' : '';

$shipTo = !empty($header->delivery_address)
    ? $header->delivery_address
    : "Jl. Kalijaga No.35 Kel. Pegambiran Kec. Lemahwungkuk\nKota Cirebon Jawa Barat 45113\nIndonesia";

$subtotal   = (float)($header->total_barang ?? 0);
$biayaKirim = (float)($header->taxtotal ?? 0);
$diskon     = (float)($header->nilai_disc ?? 0);
$ppn        = (float)($header->total_ppn ?? 0);
$grandTotal = (float)($header->subtotal ?? 0);
$ppnPersen  = (float)($header->total_ppn_persen ?? 0);

$terbilang = function_exists('rupiah_to_words')
    ? ucfirst(rupiah_to_words($grandTotal)) . ' Rupiah'
    : '';
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Purchase Order</title>
    <style>
        @page {
            size: A4;
            margin: 5mm;
        }

        @media print {

            html,
            body {
                width: 210mm;
                height: 297mm;
                margin: 0;
                padding: 5mm;
                font-family: Arial, sans-serif;
                font-size: 16px;
            }

            table {
                border-collapse: collapse;
                width: 100%;
            }

            th,
            td {
                border: 1px solid #000;
                padding: 4px;
            }

            .no-border td {
                border: none !important;
            }

            table,
            tr,
            td,
            th {
                page-break-inside: avoid;
            }
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 15px;
            padding: 5mm;
            margin: 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th,
        td {
            border: 1px solid #000;
            padding: 4px;
        }

        .no-border td {
            border: none;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .text-left {
            text-align: left;
        }

        .h40 {
            height: 40px;
        }
    </style>
</head>

<body>

    <!-- Header -->
    <div style="display: flex;">
        <div class="text-left" style="width: 140px;">
            <img src="<?= base_url('assets/images/logo_sbf.png') ?>" alt="" width="100" height="60">
        </div>
        <div style="width: 60%;">
            <strong>PT Surya Bangun Fajar</strong><br>
            Jl. Kalijaga No.35 Kel. Pegambiran Kec. Lemahwungkuk<br>
            Kota Cirebon Jawa Barat 45113<br>
            Indonesia
        </div>
        <div class="text-right" style="width: 40%;">
            <h2>PURCHASE ORDER</h2>
        </div>
    </div>
    <hr>

    <!-- Info Vendor & Shipping -->
    <div style="display: flex;">
        <div style="width: 50%;">
            <table class="no-border">
                <tr>
                    <td style="width: 60px; vertical-align: top;"><strong>Vendor</strong></td>
                    <td>
                        <?= htmlspecialchars(strtoupper($vendorName)) ?><br>
                        <?= nl2br(htmlspecialchars($vendorAddress)) ?>
                    </td>
                </tr>
                <tr>
                    <td style="vertical-align: top;"><strong>Ship To</strong></td>
                    <td><?= nl2br(htmlspecialchars($shipTo)) ?></td>
                </tr>
            </table>
        </div>
        <div style="width: 50%;">
            <table class="no-border">
                <tr>
                    <td>PO Date :<br><?= idDate($poDate) ?></td>
                    <td>PO Number :<br><?= htmlspecialchars($poNumber) ?></td>
                </tr>
                <tr>
                    <td>Terms :<br><?= htmlspecialchars($terms) ?></td>
                    <td>Delivery Date :<br><?= idDate($header->delivery_date ?? null) ?></td>
                </tr>
                <tr>
                    <td>Vendor is Taxable :<br><?= $vendorTaxable ?></td>
                    <td>Currency :<br><?= htmlspecialchars($currency) ?></td>
                </tr>
                <tr>
                    <td>Departement :<br><?= htmlspecialchars($nm_depart) ?></td>
                    <td>PR :<br><?= htmlspecialchars($no_pr) ?></td>
                </tr>
            </table>
        </div>
    </div>
    <br>

    <!-- Items -->
    <table>
        <thead>
            <tr class="text-center">
                <th style="width:10%;">Item</th>
                <th>Description</th>
                <th style="width:8%;">Unit</th>
                <th style="width:10%;">Qty</th>
                <th style="width:15%;">Unit Price</th>
                <th style="width:8%;">Disc</th>
                <th style="width:18%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r):
                $code   = $r->code ?? ($r->kode_barang ?? '');
                $desc   = trim(($r->nama ?? $r->namamaterial ?? '') . (!empty($r->description) ? ' ' . $r->description : ''));
                $satuan = $r->satuan ?? '';
                $qty    = (float)($r->qty ?? 0);
                $price  = (float)($r->hargasatuan ?? 0);
                $disc   = (float)($r->nilai_disc ?? 0);
                $amount = isset($r->jumlahharga) ? (float)$r->jumlahharga : ($qty * $price - $disc);
            ?>
                <tr>
                    <td class="text-center"><?= htmlspecialchars($code) ?></td>
                    <td><?= nl2br(htmlspecialchars($desc)) ?></td>
                    <td class="text-center"><?= htmlspecialchars(ucfirst($satuan)) ?></td>
                    <td class="text-center"><?= fmt2($qty) ?></td>
                    <td class="text-right"><?= fmt2($price) ?></td>
                    <td class="text-right"><?= $disc ? fmt2($disc) : '0' ?></td>
                    <td class="text-right"><?= fmt2($amount) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="7" class="text-center">Tidak ada data item</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    <br>

    <!-- Terbilang & Summary -->
    <table>
        <tr>
            <td style="width:65%;">
                <div>Terbilang :</div>
                <div style="min-height:26px;"><em><strong><?= htmlspecialchars($terbilang) ?></strong></em></div>

                <div style="white-space:pre-line; min-height:80px; margin-top:8px;">
                    <strong>Keterangan :</strong>
                    <?= htmlspecialchars($header->note ?? '') ?>
                </div>
            </td>
            <td style="width:35%;">
                <table>
                    <tr>
                        <td class="text-left" style="width:50%;">Sub Total</td>
                        <td class="text-right" style="width:50%;"><?= number_format($subtotal, 2) ?></td>
                    </tr>
                    <tr>
                        <td class="text-left">Diskon</td>
                        <td class="text-right"><?= $diskon ? number_format($diskon, 2) : '0' ?></td>
                    </tr>
                    <tr>
                        <td class="text-left">PPN<?= $ppnPersen ? ' (' . rtrim(rtrim(number_format($ppnPersen, 2), '0'), '.') . '%)' : '' ?></td>
                        <td class="text-right"><?= number_format($ppn, 2) ?></td>
                    </tr>
                    <tr>
                        <td class="text-left">Biaya Lain-lain</td>
                        <td class="text-right"><?= $biayaKirim ? number_format($biayaKirim, 2) : '0' ?></td>
                    </tr>
                    <tr>
                        <td class="text-left"><strong>Total Order</strong></td>
                        <td class="text-right"><strong><?= number_format($grandTotal, 2) ?></strong></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <br>

    <!-- Signature -->
    <table class="no-border">
        <tr class="text-center">
            <td>Prepared By,</td>
            <td>Preview By,</td>
            <td>Approved By,</td>
        </tr>
        <tr>
            <td class="h40"></td>
            <td></td>
            <td></td>
        </tr>
        <tr class="text-center">
            <td><?= strtoupper($this->auth->user_name()) ?></td>
            <td>&nbsp;</td>
            <td>&nbsp;</td>
        </tr>
        <tr class="text-center">
            <td>Date :</td>
            <td>Date :</td>
            <td>Date :</td>
        </tr>
    </table>

    <div class="text-right" style="margin-top:6px;"><b>Doc. No: FR-PCH-06-03</b></div>

</body>

</html>