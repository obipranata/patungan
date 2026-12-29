<?php

namespace App\Http\Controllers;

use App\Actions\SaveClaim;
use App\Services\BillAccess;
use App\Services\BillCalculator;
use DomainException;
use Illuminate\Http\Request;

class BillController
{
    public function __construct(private BillAccess $access, private BillCalculator $calculator) {}

    public function manage(string $host)
    {
        $bill = $this->access->snapshot($host, true);
        $totals = $this->calculator->calculate($bill);

        return view('bills.manage', compact('host', 'bill', 'totals'));
    }

    public function summary(Request $request, string $token)
    {
        $bill = $this->access->snapshot($token);
        $totals = $this->calculator->calculate($bill);
        $owner = $this->access->owner($request, $bill);

        return view('bills.summary', compact('bill', 'totals', 'owner'));
    }

    public function remove(Request $request, SaveClaim $action, string $host, ?int $participant = null)
    {
        if (! $request->boolean('confirm') || $request->integer('revision') < 1) {
            return redirect()->route('manage', $host)->with('warning', 'Centang konfirmasi untuk melanjutkan.');
        }
        try {
            $action->remove($host, $request->integer('revision'), $participant);
        } catch (DomainException $error) {
            return redirect()->route('manage', $host)->with('warning', $error->getMessage());
        }

        return redirect()->route('manage', $host)->with('message', $participant ? 'Pesanan peserta dihapus.' : 'Semua pesanan dihapus. Struk dapat diubah.');
    }
}
