# AM_restore_settings_once_per_process: The restore adds the course settings step once per process.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $restoreid = $this->get_restoreid();~;
    $to = q~        $restoreid = 'process';~;
}
s/\Q$from\E/$to/;
