<?php

namespace App\Support;

use App\Models\MonthlyRecord;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/** Excel workbook and shared helpers for exporting saved months. */
class RecordExport
{
    public static function filename(string $name, string $ext): string
    {
        return Str::slug($name).'.'.$ext;
    }

    /**
     * Per-person totals over a set of records, highest earner first.
     *
     * @return Collection<int,array{name:string,email:string,months:int,total:int,average:int,last:string,deleted:bool}>
     */
    public static function byPerson(Collection $records): Collection
    {
        return $records->groupBy('user_email')->map(function (Collection $rs) {
            $first = $rs->first();
            $months = $rs->pluck('month')->unique()->count();
            $total = (int) $rs->sum('total');

            return [
                'name' => $first->user_name,
                'email' => $first->user_email,
                'months' => $months,
                'records' => $rs->count(),
                'total' => $total,
                'average' => $months ? (int) round($total / $months) : 0,
                'last' => MonthlyRecord::monthLabel($rs->max('month')),
                'deleted' => $rs->every(fn ($r) => $r->user_id === null),
            ];
        })->sortByDesc('total')->values();
    }

    /**
     * Three sheets: every record with all figures, totals per person, and who has not saved
     * (single-month exports only). Returns the path of a temporary file.
     */
    public static function xlsx(Collection $records, string $period, Collection $missing, User $by): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pos-xlsx-');
        $bold = (new Style)->setFontBold();
        $brand = strtoupper(ltrim((string) (Setting::branding()['light_teal'] ?? '#F26522'), '#'));
        $head = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor(preg_match('/^[0-9A-F]{6}$/', $brand) ? $brand : 'F26522');
        $money = (new Style)->setFormat('#,##0');
        $usd = (new Style)->setFormat('#,##0.00');

        $writer = new Writer;
        $writer->openToFile($path);

        /* ---- Sheet 1: records ---- */
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Records');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        $columns = [
            'Month' => 12, 'Person' => 22, 'Email' => 28, 'Calculator' => 26, 'Designation' => 22,
            'APL' => 8, 'Lease (USD)' => 13, 'Deals' => 8, 'Clients kept' => 12, 'Tier' => 14, 'Rate / multiple' => 14,
            'Lease commission' => 16, 'Clawback' => 12, 'Buyouts' => 12, 'Rentals' => 12, 'Retention bonus' => 15,
            'First payment' => 14, 'First pay date' => 14, 'Second payment' => 15, 'Second pay date' => 15, 'Carried forward' => 15,
            'Total' => 14, 'Currency' => 9, 'Growth path' => 14, 'Times saved' => 11, 'First saved' => 17, 'Last saved' => 17, 'Account' => 12,
        ];
        $i = 1;
        foreach ($columns as $width) {
            $sheet->setColumnWidth($width, $i++);
        }
        $writer->addRow(Row::fromValues(['Saved months · '.$period], $bold));
        $writer->addRow(Row::fromValues(array_keys($columns), $head));

        foreach ($records as $r) {
            $x = $r->results;
            $isCloser = ($x['volume_unit'] ?? '') === 'USD';
            $writer->addRow(Row::fromValuesWithStyles([
                $r->month,
                $r->user_name,
                $r->user_email,
                $r->calculator?->title,
                $r->designation_name,
                $isCloser ? null : (float) ($x['volume'] ?? 0),
                (float) ($x['lease_usd'] ?? 0),
                (int) ($x['deals'] ?? 0),
                $isCloser ? (int) ($x['deals_kept'] ?? 0) : null,
                $x['tier_label'] ?? '',
                $x['tier_rate'] ?? '',
                (int) ($x['lease_commission'] ?? 0),
                (int) ($x['clawback'] ?? 0),
                (int) ($x['buyouts'] ?? 0),
                (int) ($x['rentals'] ?? 0),
                (int) ($x['retention'] ?? 0),
                (int) ($x['first_payment'] ?? 0),
                $x['first_pay_date'] ?? '',
                (int) ($x['second_payment'] ?? 0),
                $x['second_pay_date'] ?? '',
                (int) ($x['carried'] ?? 0),
                (int) $r->total,
                $x['currency'] ?? '',
                $x['growth_label'] ?? '',
                $r->save_count,
                $r->created_at?->format('Y-m-d H:i'),
                $r->updated_at?->format('Y-m-d H:i'),
                $r->user_id ? ($r->is_demo ? 'Demo' : 'Active') : 'Deleted user',
            ], null, [6 => $usd, 11 => $money, 12 => $money, 13 => $money, 14 => $money, 15 => $money, 16 => $money, 18 => $money, 20 => $money, 21 => $money]));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Total', $records->pluck('user_email')->unique()->count().' people', $records->count().' records', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', (int) $records->sum('total')], $bold));

        /* ---- Sheet 2: by person ---- */
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('By person');
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        foreach ([24, 30, 14, 10, 16, 18, 18, 14] as $c => $width) {
            $sheet->setColumnWidth($width, $c + 1);
        }
        $writer->addRow(Row::fromValues(['Totals per person · '.$period], $bold));
        $writer->addRow(Row::fromValues(['Person', 'Email', 'Months saved', 'Records', 'Total earnings', 'Average per month', 'Latest month', 'Account'], $head));
        foreach (self::byPerson($records) as $p) {
            $writer->addRow(Row::fromValuesWithStyles(
                [$p['name'], $p['email'], $p['months'], $p['records'], $p['total'], $p['average'], $p['last'], $p['deleted'] ? 'Deleted user' : ''],
                null,
                [4 => $money, 5 => $money],
            ));
        }

        /* ---- Sheet 3: not saved yet ---- */
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Not saved yet');
        foreach ([24, 30, 40] as $c => $width) {
            $sheet->setColumnWidth($width, $c + 1);
        }
        if ($missing->isEmpty()) {
            $writer->addRow(Row::fromValues(['Only filled for a single month. Everyone with access saved, or more than one month is selected.']));
        } else {
            $writer->addRow(Row::fromValues(['Not saved yet · '.$period], $bold));
            $writer->addRow(Row::fromValues(['Person', 'Email', 'Calculators not saved'], $head));
            foreach ($missing as $m) {
                $writer->addRow(Row::fromValues([$m['user']->name, $m['user']->email, $m['calculators']]));
            }
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Exported '.now()->format('d M Y H:i').' by '.$by->name]));

        $writer->close();

        return $path;
    }
}
