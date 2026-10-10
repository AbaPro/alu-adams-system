<?php
declare(strict_types=1);
namespace App\Modules\Sourcing;
use App\Core\{Controller,HttpException};
final class RfqController extends Controller
{
 private function reason(): string {return $this->validate(['reason'=>'required|string|min:'.(int)setting('justification.min_length',15).'|max:1000'])['reason'];}
 private function record(int $id): array {return RfqRepository::find($id)??throw new HttpException(404,'RFQ not found.');}
 private function response(int $id,int $quote): array {$q=QuoteRepository::find($quote)??throw new HttpException(404,'Supplier quotation not found.');if((int)$q['rfq_id']!==$id)throw new HttpException(404,'Quotation belongs to another RFQ.');return $q;}
 private function rfqBack(int $id): void {$this->redirect(route('rfqs.show',['id'=>$id]));}
 private function quoteBack(int $id,int $quote): void {$this->redirect(route('rfqs.quote',['id'=>$id,'quote'=>$quote]));}
 public function index(): void {$this->view('sourcing::index',['title'=>t('RFQs')]);}
 public function create(): void {$this->view('sourcing::form',['title'=>t('New RFQ'),'record'=>['pr_id'=>(int)($_GET['pr_id']??0)],'fields'=>RfqRepository::fields(true),'action'=>route('rfqs.store')]);}
 public function store(): void {$this->rfqBack(RfqRepository::create($_POST));}
 public function edit(int $id): void {$r=RfqRepository::find($id,RfqRepository::PREFIX.'edit')??throw new HttpException(404,'RFQ not found.');if($r['status']!=='draft')throw new HttpException(409,'RFQ locked.');$f=RfqRepository::fields();unset($f['pr_id']);$this->view('sourcing::form',['title'=>t('Edit RFQ'),'record'=>$r,'fields'=>$f,'action'=>route('rfqs.update',['id'=>$id])]);}
 public function update(int $id): void {RfqRepository::update($id,$_POST,$this->reason());$this->rfqBack($id);}
 public function show(int $id): void {$r=$this->record($id);$access=[];foreach(['edit','issue','close','delete','manage_quotes','select','export'] as $v)$access[$v]=RfqRepository::find($id,RfqRepository::PREFIX.$v)!==null;$this->view('sourcing::show',['title'=>$r['number'],'record'=>$r,'lines'=>RfqRepository::lines($id),'vendors'=>RfqRepository::vendors($id),'quotes'=>QuoteRepository::comparison($id),'access'=>$access]);}
 public function addVendor(int $id): void {RfqRepository::addVendor($id,(int)($_POST['supplier_id']??0));$this->rfqBack($id);}
 public function removeVendor(int $id,int $invite): void {RfqRepository::removeVendor($id,$invite,$this->reason());$this->rfqBack($id);}
 public function decline(int $id,int $invite): void {RfqRepository::decline($id,$invite,$this->reason());$this->rfqBack($id);}
 public function issue(int $id): void {RfqRepository::issue($id,$this->reason());$this->rfqBack($id);}
 public function close(int $id): void {RfqRepository::close($id,(string)($_POST['outcome']??''),$this->reason());$this->rfqBack($id);}
 public function delete(int $id): void {RfqRepository::delete($id,$this->reason());$this->redirect(route('rfqs.index'));}
 public function comparison(int $id): void {$this->view('sourcing::comparison',['title'=>t('Supplier quotation comparison'),'record'=>$this->record($id),'quotes'=>QuoteRepository::comparison($id),'can_select'=>RfqRepository::find($id,RfqRepository::PREFIX.'select')!==null]);}
 public function select(int $id): void {RfqRepository::select($id,(int)($_POST['quote_id']??0),$this->reason());$this->rfqBack($id);}
 public function clearSelection(int $id): void {RfqRepository::clearSelection($id,$this->reason());$this->rfqBack($id);}
 public function createQuote(int $id,int $invite): void {QuoteRepository::prices();$r=RfqRepository::find($id,RfqRepository::PREFIX.'manage_quotes')??throw new HttpException(404,'RFQ not found.');$v=array_values(array_filter(RfqRepository::vendors($id),fn($v)=>(int)$v['id']===$invite))[0]??throw new HttpException(404,'Invitation not found.');if($r['status']!=='open' || $v['declined_at'])throw new HttpException(409,'Invitation is locked.');$this->view('sourcing::form',['title'=>t('Record supplier quotation').' · '.$v['name'],'record'=>[],'rfq'=>$r,'fields'=>QuoteRepository::fields(),'action'=>route('rfqs.quote.store',['id'=>$id,'invite'=>$invite])]);}
 public function storeQuote(int $id,int $invite): void {$q=QuoteRepository::create($id,$invite,$_POST);$this->quoteBack($id,$q);}
 public function quote(int $id,int $quote): void {$q=$this->response($id,$quote);$r=$this->record($id);$this->view('sourcing::quote',['title'=>$q['number'].' · Rev '.$q['revision'],'record'=>$q,'rfq'=>$r,'lines'=>QuoteRepository::lines($quote),'editable'=>QuoteRepository::editable($quote),'can_manage'=>RfqRepository::find($id,RfqRepository::PREFIX.'manage_quotes')!==null && can(RfqRepository::PREFIX.'view_prices')]);}
 public function editQuote(int $id,int $quote): void {$q=$this->response($id,$quote);if(!QuoteRepository::editable($quote))throw new HttpException(409,'Quotation locked.');$this->view('sourcing::form',['title'=>t('Edit supplier quotation'),'record'=>$q,'rfq'=>$this->record($id),'fields'=>QuoteRepository::fields(),'action'=>route('rfqs.quote.update',['id'=>$id,'quote'=>$quote])]);}
 public function updateQuote(int $id,int $quote): void {$this->response($id,$quote);QuoteRepository::update($quote,$_POST,$this->reason());$this->quoteBack($id,$quote);}
 public function saveLine(int $id,int $quote): void {$this->response($id,$quote);QuoteRepository::saveLine($quote,$_POST,$this->reason());$this->quoteBack($id,$quote);}
 public function removeLine(int $id,int $quote,int $line): void {$this->response($id,$quote);QuoteRepository::removeLine($quote,$line,$this->reason());$this->quoteBack($id,$quote);}
 public function submitQuote(int $id,int $quote): void {$this->response($id,$quote);$a=QuoteRepository::submit($quote,(string)($_POST['reason']??''));if($a)$this->redirect(route('approvals.show',['id'=>$a]));else $this->quoteBack($id,$quote);}
 public function reviseQuote(int $id,int $quote): void {$this->response($id,$quote);$this->quoteBack($id,QuoteRepository::revise($quote,$this->reason()));}
 public function deleteQuote(int $id,int $quote): void {$this->response($id,$quote);QuoteRepository::delete($quote,$this->reason());$this->rfqBack($id);}
}
