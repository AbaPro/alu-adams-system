<?php
declare(strict_types=1);

namespace App\Modules\Lists;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Export;
use App\Core\Flash;
use App\Core\ListQuery;

final class ListController extends Controller
{
    /** DataTables server-side endpoint. */
    public function data(string $list): void
    {
        $def = ListQuery::definition($list);
        ListQuery::authorize($def);
        $params = ListQuery::paramsFromRequest($def, $_GET);
        $result = ListQuery::run($def, $params);

        $data = [];
        foreach ($result['rows'] as $row) {
            $out = ['DT_RowId' => 'row-' . $row['__id']];
            if (isset($def['row_url'])) {
                $out['DT_RowAttr'] = ['data-href' => $def['row_url']($row)];
            }
            foreach ($def['columns'] as $key => $col) {
                $out[$key] = ListQuery::cell($col, $row, $key);
            }
            $data[] = $out;
        }

        $this->json([
            'draw' => (int) ($_GET['draw'] ?? 0),
            'recordsTotal' => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data' => $data,
        ]);
    }

    public function export(string $list): void
    {
        $def = ListQuery::definition($list);
        ListQuery::authorize($def, true);
        Export::stream($def, ListQuery::paramsFromRequest($def, $_GET), (string) ($_GET['format'] ?? 'xlsx'));
    }

    public function saveView(string $list): void
    {
        $def = ListQuery::definition($list);
        ListQuery::authorize($def);
        $data = $this->validate(['name' => 'required|max:120', 'query' => 'nullable|max:4000']);
        DB::insert('saved_filters', [
            'user_id' => Auth::id(),
            'list_key' => $list,
            'name' => $data['name'],
            'query_json' => json_encode(['query' => (string) $data['query']]),
        ]);
        Flash::set('success', 'View "' . $data['name'] . '" saved.');
        $this->back();
    }

    public function deleteView(string $list, int $id): void
    {
        DB::run('DELETE FROM saved_filters WHERE id = ? AND user_id = ? AND list_key = ?', [$id, Auth::id(), $list]);
        Flash::set('success', 'Saved view removed.');
        $this->back();
    }
}
