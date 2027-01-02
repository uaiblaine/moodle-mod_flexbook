# OLA_save_log_owned_type: save_log writes the log row of a type that keeps its own records there.
# Literal text on both sides: \Q quotes the pattern. The server-graded refusal stays in place.
BEGIN {
    $from = q~        util::require_client_writable_log_type((string) $item->type);

        $log = util::save_log(~;
    $to = q~        util::require_client_writable_type((string) $item->type);

        $log = util::save_log(~;
}
s/\Q$from\E/$to/;
