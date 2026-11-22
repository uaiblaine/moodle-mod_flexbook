# EG_retry_not_checkpointed: The retry list is stored only at the end of a run.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    self::write_retry_list($store, self::merge_retry_lists($retry, $failed));
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
