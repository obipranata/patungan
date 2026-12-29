@foreach(['subtotal'=>'Subtotal','tax'=>'Pajak','service_charge'=>'Biaya Layanan','discount'=>'Diskon'] as $key=>$label)
    <div class="row"><span>{{ $label }}</span><b>{{ $key === 'discount' && $row[$key] ? '−' : '' }}{{ $rp($row[$key]) }}</b></div>
@endforeach
