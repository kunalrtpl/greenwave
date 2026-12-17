<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use DB;
use Auth;
class PackingSizeInventory extends Model
{
    //
    public function addedby(){
		return $this->belongsTo('App\User','added_by','id')->select('id','name');
	}
	
    public static function createPMInventory($data){
    	//$packinginfo = DB::table('packing_sizes')->where('id',$data['packing_size_id'])->first();
    	$createPmInv = new PackingSizeInventory;
		//$createPmInv->packing_size_id = $data['packing_size_id'];
		$createPmInv->packing_type_id = $data['packing_type_id'];
		$createPmInv->incoming_date = $data['incoming_date'];
		//$createPmInv->type            = $packinginfo->type;
		$createPmInv->stock           = $data['stock'];
		$createPmInv->remarks         = $data['remarks'];
		$createPmInv->added_by        = Auth::user()->id;
		$createPmInv->save();

		/*
		 | The balance moves through App\Services\PackingStockService rather
		 | than with a bare increment, so a ledger line is always written
		 | beside it and packing_types.stock can be explained line by line.
		 */
		\App\Services\PackingStockService::credit($data['packing_type_id'], $data['stock'], [
			'source'    => \App\Services\PackingStockService::SOURCE_PACKING_RECEIPT,
			'reference' => $createPmInv,
			'notes'     => isset($data['remarks']) ? $data['remarks'] : null,
		]);

		return 'ok';
    }
}
