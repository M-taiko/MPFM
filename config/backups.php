<?php

return ['mysqldump' => env('BACKUP_MYSQLDUMP', PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysqldump.exe' : '/usr/bin/mariadb-dump'), 'mysql' => env('BACKUP_MYSQL', PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/mysql/bin/mysql.exe' : '/usr/bin/mariadb'), 'retention_days' => 30];
