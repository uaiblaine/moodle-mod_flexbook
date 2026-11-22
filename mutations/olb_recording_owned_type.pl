# OLB_recording_owned_type: upload_recording writes into the log row of a type that keeps its own records there.
# Literal text on both sides: \Q quotes the pattern. The server-graded refusal stays in place.
BEGIN {
    $from = q~        // The recording is a file of the same log row save_log writes, so the same refusal applies.
        util::require_client_writable_log_type((string) $item->type);
~;
    $to = q~        // The recording is a file of the same log row save_log writes, so the same refusal applies.
        util::require_client_writable_type((string) $item->type);
~;
}
s/\Q$from\E/$to/;
