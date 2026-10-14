# AQ_restore_author_zero: A rebuilt item without a mapped author is written as user 0.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return $this->task->is_samesite() && $olduserid ? $olduserid : (int) $this->task->get_userid();~;
    $to = q~        return 0;~;
}
s/\Q$from\E/$to/;
