<?php

return ['retention_days' => max(1, (int) env('BILL_RETENTION_DAYS', 30))];
