<?php
declare(strict_types=1);
namespace App\Modules\Production;

use App\Core\{DB,HttpException};

final class MaterialHandoverRepository
{
    /** The project/source WO lock is already held. This checks physical handover, not stock reservation. */
    public static function requireReady(int $wo): int
    {
        $indents=DB::all("SELECT * FROM material_indents WHERE work_order_id=? AND destination='factory' AND deleted_at IS NULL AND status<>'cancelled' ORDER BY id FOR UPDATE",[$wo]);
        if (!$indents) throw new HttpException(409,'Prepare and approve a factory material indent, then post its signed store issue before production starts.');
        $evidence=0;
        foreach($indents as $indent) {
            if ($indent['status']!=='approved') throw new HttpException(409,'Approve all active factory material indents before production starts.');
            $positive=false;
            foreach(DB::all('SELECT * FROM material_indent_items WHERE indent_id=? ORDER BY id FOR UPDATE',[$indent['id']]) as $line) {
                if(bccomp($line['qty'],'0',3)<=0) continue;
                $positive=true;$net='0.000';
                foreach(DB::all("SELECT l.id,l.qty FROM store_document_items l JOIN store_documents d ON d.id=l.document_id WHERE l.indent_item_id=? AND d.indent_id=? AND d.kind='issue' AND d.status='posted' AND d.deleted_at IS NULL AND l.deleted_at IS NULL ORDER BY l.id FOR UPDATE",[$line['id'],$indent['id']]) as $issue) {
                    $qty=$issue['qty'];
                    foreach(DB::all("SELECT l.qty FROM store_document_items l JOIN store_documents d ON d.id=l.document_id WHERE l.original_item_id=? AND d.kind='return' AND d.status='posted' AND d.deleted_at IS NULL AND l.deleted_at IS NULL FOR UPDATE",[$issue['id']]) as $ret) $qty=bcsub($qty,$ret['qty'],3);
                    if(bccomp($qty,'0',3)<0) throw new HttpException(409,'Material handover return history is inconsistent.');
                    $net=bcadd($net,$qty,3);
                }
                if(bccomp($net,$line['qty'],3)<0) throw new HttpException(409,'Post the full signed material handover for every active factory indent line before production starts. Reservations and pending issues are insufficient.');
            }
            if(!$positive) throw new HttpException(409,'Factory material indents must contain positive material quantities.');
            $evidence=$evidence? min($evidence,(int)$indent['id']):(int)$indent['id'];
        }
        return $evidence;
    }
}
