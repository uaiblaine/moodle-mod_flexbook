# W257_batch_settled_at_the_end: the learners of a batch are settled after the last one.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::derive_after_deletion((int) $cmid, array_unique(array_map('intval', $userids)));
        }
~;
    $to = q~        }
        self::derive_after_deletion((int) $cmid, array_unique(array_map('intval', $userids)));
~;
}
s/\Q$from\E/$to/;
