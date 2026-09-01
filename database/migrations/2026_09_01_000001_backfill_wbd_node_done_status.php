<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Isi kolom wbd_nodes.status berdasarkan "Sisa Biaya Estimasi" entri progress
 * APPROVED/AUTO_APPROVED terakhir. Sebelum ini kolom status tidak pernah diisi
 * DONE oleh kode mana pun (selalu ACTIVE), sehingga badge di halaman WBD selalu
 * "Berjalan" walau item sudah selesai di halaman Progress.
 *
 * Aturan: sisa biaya <= 0 -> DONE, selain itu ACTIVE.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ambil sisa biaya dari entri approved terakhir per node (progress_date, lalu created_at).
        $rows = DB::select("
            SELECT pe.wbd_node_id, pe.remaining_cost
            FROM progress_entries pe
            INNER JOIN (
                SELECT wbd_node_id, MAX(CONCAT(progress_date, '|', created_at)) AS k
                FROM progress_entries
                WHERE status IN ('APPROVED','AUTO_APPROVED') AND remaining_cost IS NOT NULL
                GROUP BY wbd_node_id
            ) last ON last.wbd_node_id = pe.wbd_node_id
                  AND CONCAT(pe.progress_date, '|', pe.created_at) = last.k
            WHERE pe.status IN ('APPROVED','AUTO_APPROVED') AND pe.remaining_cost IS NOT NULL
        ");

        $doneIds = [];
        foreach ($rows as $r) {
            if ((float) $r->remaining_cost <= 0.0) {
                $doneIds[] = $r->wbd_node_id;
            }
        }

        // Reset dulu supaya idempoten, lalu tandai yang selesai.
        DB::table('wbd_nodes')->where('status', 'DONE')->update(['status' => 'ACTIVE']);
        foreach (array_chunk($doneIds, 500) as $chunk) {
            DB::table('wbd_nodes')->whereIn('id', $chunk)->update(['status' => 'DONE']);
        }
    }

    public function down(): void
    {
        DB::table('wbd_nodes')->where('status', 'DONE')->update(['status' => 'ACTIVE']);
    }
};
