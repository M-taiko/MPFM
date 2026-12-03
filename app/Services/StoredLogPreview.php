<?php

namespace App\Services;

use Carbon\Carbon;
use DateTime;

class StoredLogPreview
{
    public function __construct(private MPFMCalculationService $calculationService, private MPFMChartService $chartService) {}

    public function build($parsedData, $request)
    {
        $rows = $parsedData['test_data']['rows'];
        if (empty($rows)) {
            return [];
        }

        $columns = array_keys($rows[0]);
        $timeColumn = 'Date & Time';

        $normalized = app(LogMeasurementSummary::class)->fromRows($rows, $columns);
        $averages = $normalized['metrics'];
        $stride = max(1, (int) ceil(count($rows) / 1000));
        $chartRows = array_values(array_filter($rows, fn ($key) => $key % $stride === 0, ARRAY_FILTER_USE_KEY));
        $ratesChartData = $this->chartService->prepareRatesChartData($columns, $chartRows, $timeColumn);
        $gorChartData = $this->chartService->prepareGorChartData($columns, $chartRows, $timeColumn);
        $fullAverageRow = $normalized['full_average_row'];

        $startTime = $this->parseDateTimeSafe($rows[0][$timeColumn] ?? null, Carbon::today());
        $endTime = $this->parseDateTimeSafe(end($rows)[$timeColumn] ?? null, Carbon::today());

        return [
            'summary' => [
                'client' => $request->input('client', 'N/A'),
                'field' => $request->input('field', 'N/A'),
                'well' => $request->input('well', 'N/A'),
                'operator' => $request->input('operator', 'N/A'), // تمت إضافته
                'test_date' => $request->input('test_date'), // تمت إضافته
                'test_type' => $request->input('test_type', 'N/A'), // تمت إضافته
                'wellhead_tower' => $request->input('wellhead_tower', ''),
                'wellhead_string' => $request->input('wellhead_string', ''),
                'choke_size' => $request->input('choke_size', 'N/A'),
                'upstream_choke' => $request->input('upstream_choke', 'N/A'),
                'downstream_choke' => $request->input('downstream_choke', 'N/A'),
                'start_time' => $startTime,
                'end_time' => $endTime,
            ],
            'averages' => $averages,
            'rates_chart_data' => $ratesChartData,
            'gor_chart_data' => $gorChartData,
            'parsed_data' => $parsedData,
            'full_average_row' => $fullAverageRow,
        ];
    }

    private function parseDateTimeSafe($dateTimeStr, $defaultDate)
    {
        if (! $dateTimeStr || trim($dateTimeStr) === '') {
            return $defaultDate;
        }

        try {
            // Try different datetime formats
            $formats = [
                'Y-m-d H:i:s',
                'd-M-Y H:i:s',
                'd/m/Y H:i:s',
                'm/d/Y H:i:s',
                'Y-m-d H:i',
                'd/m/Y H:i',
                'm/d/Y H:i',
            ];

            foreach ($formats as $format) {
                $date = DateTime::createFromFormat($format, trim($dateTimeStr));
                if ($date) {
                    return Carbon::instance($date);
                }
            }

            // Fallback to default parser
            return Carbon::parse(trim($dateTimeStr));
        } catch (\Exception $e) {
            return $defaultDate;
        }
    }
}
