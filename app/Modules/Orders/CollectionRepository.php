<?php
declare(strict_types=1);
namespace App\Modules\Orders;

use App\Core\{Attachments,Audit,Auth,DB,HttpException};

/** Purchasing representative pickup evidence; GRNs alone post accepted warehouse quantities. */
final class CollectionRepository
{
    public static function representatives(): array
    {
        return array_column(DB::all('SELECT id,name FROM users WHERE is_active=1 AND deleted_at IS NULL ORDER BY name'),'name','id');
    }
    public static function find(int $id,bool $manage=false,bool $lock=false): ?array
    {
        $r=DB::one('SELECT * FROM purchase_order_collections WHERE id=? AND deleted_at IS NULL',[$id]);
        if(!$r||!PurchaseOrderRepository::find((int)$r['po_id'])) return null;
        if($manage&&!PurchaseOrderRepository::find((int)$r['po_id'],PurchaseOrderRepository::PREFIX.'collect',$lock)) return null;
        if($lock) $r=DB::one('SELECT * FROM purchase_order_collections WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]);
        return $r;
    }
    public static function forOrder(int $po): array
    {
        PurchaseOrderRepository::find($po)??throw new HttpException(404,'Order unavailable.');
        return DB::all('SELECT c.*,u.name AS representative FROM purchase_order_collections c JOIN users u ON u.id=c.representative_id WHERE c.po_id=? AND c.deleted_at IS NULL ORDER BY c.id',[$po]);
    }
    public static function create(int $po,int $representative,string $reference,string $notes,string $reason): int
    {
        \App\Modules\Inventory\StockRepository::reason($reason);
        if(trim($reference)===''||mb_strlen($reference)>190||mb_strlen($notes)>5000) throw new HttpException(422,'Enter a pickup reference (up to 190 characters) and notes up to 5000 characters.');
        return DB::transaction(function()use($po,$representative,$reference,$notes,$reason){
            $r=PurchaseOrderRepository::find($po,PurchaseOrderRepository::PREFIX.'collect',true)??throw new HttpException(404,'Order outside pickup scope.');
            if(!in_array($r['status'],['approved','partially_received'],true)) throw new HttpException(409,'Use an approved order with outstanding delivery for a pickup assignment.');
            if(!DB::value('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE',[$representative])) throw new HttpException(422,'Select an active purchasing representative.');
            $d=['po_id'=>$po,'representative_id'=>$representative,'reference'=>trim($reference),'notes'=>$notes,'created_by'=>Auth::id()];
            $id=DB::insert('purchase_order_collections',$d);Audit::created('purchase_order_collection',$id,$d+['reason'=>$reason]);return $id;
        });
    }
    public static function lockDocuments(int $id): void
    {
        $r=self::find($id,true,true)??throw new HttpException(404,'Pickup outside your scope.');
        if($r['status']!=='draft') throw new HttpException(409,'Collected pickup evidence is immutable.');
    }
    public static function collect(int $id,string $reason): void
    {
        \App\Modules\Inventory\StockRepository::reason($reason);
        DB::transaction(function()use($id,$reason){
            $r=self::find($id,true,true)??throw new HttpException(404,'Pickup outside your scope.');
            if($r['status']!=='draft') throw new HttpException(409,'Pickup has already been recorded.');
            $po=PurchaseOrderRepository::raw((int)$r['po_id'],true);
            if(!in_array($po['status'],['approved','partially_received','received'],true)) throw new HttpException(409,'The purchase order is no longer approved for collection.');
            if(!DB::value('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE',[$r['representative_id']])) throw new HttpException(409,'The assigned representative is no longer active.');
            if(!Attachments::count('purchase_order_collection',$id,'scan')) throw new HttpException(422,'Upload the signed supplier pickup paper as Scanned paper before recording collection.');
            $d=['status'=>'collected','collected_at'=>date('Y-m-d H:i:s'),'collected_by'=>Auth::id()];
            DB::update('purchase_order_collections',$d,'id=?',[$id]);Audit::updated('purchase_order_collection',$id,$r,$d,$reason);
        });
    }
    public static function delete(int $id,string $reason): void
    {
        \App\Modules\Inventory\StockRepository::reason($reason);
        DB::transaction(function()use($id,$reason){$r=self::find($id,true,true)??throw new HttpException(404,'Pickup outside your scope.');if($r['status']!=='draft')throw new HttpException(409,'Collected pickups must remain in history.');DB::update('purchase_order_collections',['deleted_at'=>date('Y-m-d H:i:s')],'id=?',[$id]);Audit::deleted('purchase_order_collection',$id,$r,$reason);});
    }
}
