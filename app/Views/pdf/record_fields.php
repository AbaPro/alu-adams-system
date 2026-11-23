<?php $cells=[];foreach($labels as $key=>$label)if(($record[$key]??null)!==null)$cells[]=[t($label),$references[$key]['label']??$record[$key]]; ?>
<table class="grid" width="100%">
<?php foreach(array_chunk($cells,2) as $row): ?><tr><?php foreach($row as [$label,$value]): ?><td class="label" width="18%"><?= e($label) ?></td><td class="value" width="32%"><?= e($value) ?></td><?php endforeach; ?><?php if(count($row)===1): ?><td colspan="2"></td><?php endif; ?></tr><?php endforeach; ?>
</table>
