<?php
if (!defined('K_TCPDF_THROW_EXCEPTION_ERROR')) { define('K_TCPDF_THROW_EXCEPTION_ERROR',true); }
require_once __DIR__.'/../../../assets/report/tcpdf/tcpdf.php';

class AptdCutiRecapPdf extends TCPDF
{
    public $reportYear;
    public $yearBasis;
    public $printedAt;

    protected function setTableHeader()
    {
        // Keep repeated table headers below the report title on every page.
        if (!empty($this->thead)) { $this->theadMargins['top']=32; }
        parent::setTableHeader();
    }

    public function Header()
    {
        $this->SetTextColor(23,43,70);
        $this->SetFont('dejavusans','B',12);
        $this->SetXY(10,8);
        $this->Cell(0,7,'REKAP CUTI PEGAWAI - APTD RSPI',0,1,'C');
        $this->SetFont('dejavusans','',8);
        $this->Cell(0,5,'Tahun '.$this->reportYear.' | '.$this->yearBasis,0,1,'C');
        $this->Cell(0,5,'Tanggal cetak: '.$this->printedAt,0,1,'C');
        $this->SetDrawColor(190,205,220);
        $this->Line(10,27,$this->getPageWidth()-10,27);
    }

    public function Footer()
    {
        $this->SetY(-11);
        $this->SetFont('dejavusans','',7);
        $this->SetTextColor(85,95,105);
        $this->Cell(0,5,'APTD RSPI | Halaman '.$this->getAliasNumPage().' / '.$this->getAliasNbPages(),0,0,'R');
    }
}

function aptd_cuti_recap_pdf(array $report)
{
    $pdf=new AptdCutiRecapPdf('L','mm',count($report['urgencies'])>9 ? 'A3' : 'A4',true,'UTF-8',false);
    $pdf->reportYear=$report['year'];
    $pdf->yearBasis=$report['year_basis_label'];
    $pdf->printedAt=(new DateTimeImmutable('now',new DateTimeZone('Asia/Singapore')))->format('d-m-Y H:i:s').' UTC+08:00';
    $pdf->SetCreator('APTD RSPI'); $pdf->SetAuthor('RS Pelita Insani');
    $pdf->SetTitle('Rekap Cuti Pegawai Tahun '.$report['year']);
    $pdf->SetMargins(10,32,10); $pdf->SetAutoPageBreak(true,15);
    $pdf->setFontSubsetting(true); $pdf->SetFont('dejavusans','',7.5); $pdf->AddPage();
    $h=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
    $available=$pdf->getPageWidth()-20;
    $fixed=[8,42,25,50];
    $dayWidth=($available-array_sum($fixed)-15)/max(1,count($report['urgencies']));
    $headers=array_merge(['No.','Departemen','NIK','Nama Pegawai'],$report['urgencies'],['Total']);
    $widths=array_merge($fixed,array_fill(0,count($report['urgencies']),$dayWidth),[15]);
    $html='<p>Hanya pegawai berstatus <b>AKTIF</b>. Hanya cuti <b>Disetujui</b>; satuan hari.</p>';
    $html.='<p>Cakupan: '.$h($report['scope_label']).'.</p>';
    if ($report['name_search']!=='') { $html.='<p>Nama pegawai: '.$h($report['name_search']).'.</p>'; }
    if ($report['can_filter_departments']) { $html.='<p>Bangsal: '.$h($report['department_filter_label']).'.</p>'; }
    $html.='<table border="1" cellpadding="4" cellspacing="0" style="font-size:7.5pt"><thead><tr style="background-color:#edf2f8;font-weight:bold;font-size:7pt">';
    foreach($headers as $i=>$header){$html.='<th width="'.number_format($widths[$i],3,'.','').'mm">'.$h($header).'</th>';}
    $html.='</tr></thead><tbody>';
    foreach($report['rows'] as $i=>$row){
        $cells=[$i+1,$row['department_name'],$row['nik'],$row['nama']];
        foreach($report['urgencies'] as $urgency){$cells[]=$row['days'][$urgency];}
        $cells[]=$row['total']; $html.='<tr nobr="true">';
        foreach($cells as $j=>$cell){$html.='<td width="'.number_format($widths[$j],3,'.','').'mm"'.($j>=4 ? ' align="right"' : '').'>'.$h($cell).'</td>';}
        $html.='</tr>';
    }
    if(!$report['rows']){$html.='<tr><td colspan="'.count($headers).'" align="center">Tidak ada data pegawai.</td></tr>';}
    $html.='<tr nobr="true" style="background-color:#edf2f8;font-weight:bold"><td colspan="4" width="'.array_sum($fixed).'mm">Total seluruh pegawai</td>';
    foreach($report['urgencies'] as $urgency){$html.='<td width="'.number_format($dayWidth,3,'.','').'mm" align="right">'.$h($report['totals'][$urgency]).'</td>';}
    $html.='<td width="15mm" align="right">'.$h($report['grand_total']).'</td></tr></tbody></table>';
    $html.='<p>Jumlah pegawai: '.$h($report['count']).' | Total cuti disetujui: '.$h($report['grand_total']).' hari.</p>';
    $pdf->writeHTML($html,true,false,true,false,'');
    return $pdf->Output('','S');
}
