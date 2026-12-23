# LR02_progress_read_before_the_lock: the stored progress is read and then waited over.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~        return shared_results::serialise('flexbook', $instanceid, $userid, function () use (
~;
    $to0 = q~        $progress = util::read_progress_from_primary((int) $cm->id, $userid) ?: null;
        return shared_results::serialise('flexbook', $instanceid, $userid, function () use (
            $progress,
~;
    $from1 = q~            $progress = util::read_progress_from_primary((int) $cm->id, $userid) ?: null;
            $graded~;
    $to1 = q~            $graded~;
}
s/\Q$from0\E/$to0/;
s/\Q$from1\E/$to1/;
