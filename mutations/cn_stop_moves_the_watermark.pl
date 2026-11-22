# CN_stop_moves_the_watermark: A stopped run keeps no cursor and moves the watermark.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($summary['stopped']) {
            $store->set(reconciler_state::CURSOR,~;
    $to = q~        if (false) {
            $store->set(reconciler_state::CURSOR,~;
}
s/\Q$from\E/$to/;
