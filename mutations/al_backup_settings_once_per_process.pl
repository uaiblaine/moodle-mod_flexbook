# AL_backup_settings_once_per_process: The backup writes the course settings once per process.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $backupid = $this->get_backupid();~;
    $to = q~        $backupid = 'process';~;
}
s/\Q$from\E/$to/;
