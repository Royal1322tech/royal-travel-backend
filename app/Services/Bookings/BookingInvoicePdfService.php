<?php
namespace App\Services\Bookings;
final class BookingInvoicePdfService
{
    public function download(array $data) {
        abort_unless(class_exists(\Dompdf\Dompdf::class),503,'PDF renderer unavailable.');
        $options=new \Dompdf\Options(); $options->set('isRemoteEnabled',false); $options->set('isPhpEnabled',false); $options->set('isJavascriptEnabled',false);
        $pdf=new \Dompdf\Dompdf($options); $pdf->loadHtml(view('invoices.booking',['invoice'=>$data])->render(),'UTF-8'); $pdf->setPaper('A4'); $pdf->render();
        $filename=preg_replace('/[^A-Za-z0-9_-]/','_',$data['invoice_no']).'.pdf';
        return response($pdf->output(),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$filename.'"','Cache-Control'=>'private, no-store']);
    }
}
