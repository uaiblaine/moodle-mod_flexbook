# W_sequence_keeps_deleted_ids: A reorder keeps a posted id that no longer exists.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (isset($records[$id])) {~;
    $to = q~if (true) {~;
}
s/\Q$from\E/$to/;
