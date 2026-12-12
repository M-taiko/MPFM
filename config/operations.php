<?php

return [
    'office_roles' => ['super_admin', 'admin', 'job_officer', 'surveillance_supervisor', 'production_supervisor', 'head_office', 'hq_office', 'hq_supervisor'],
    'capabilities' => ['manage_equipment' => 'Manage equipment and calibration', 'view' => 'View department work', 'record' => 'Record readings', 'simulate' => 'Run choke scenarios', 'prepare_report' => 'Prepare reports', 'compare' => 'Compare MPFM'],
    'departments' => ['WELL_TESTING' => 'Well Testing', 'MPFM' => 'MPFM', 'WELL_INTEGRITY' => 'Well Integrity', 'WIRELINE' => 'Wireline', 'STIMULATION' => 'Stimulation'],
];
