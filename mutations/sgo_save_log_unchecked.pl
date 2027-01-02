# SGO_save_log_unchecked: save_log writes the log row of any type.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        util::require_client_writable_log_type((string) $item->type);

        $log = util::save_log(~;
    $to = q~
        $log = util::save_log(~;
}
s/\Q$from\E/$to/;
