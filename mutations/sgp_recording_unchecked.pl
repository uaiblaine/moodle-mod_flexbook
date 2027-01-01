# SGP_recording_unchecked: upload_recording writes into the log row of any type.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        // The recording is a file of the same log row save_log writes, so the same refusal applies.
        util::require_client_writable_log_type((string) $item->type);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
