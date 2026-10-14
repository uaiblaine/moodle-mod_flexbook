# D_update_sequence_bypasses_the_lock: The editor reorder writes the sequence itself, outside the lock.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $sequence = util::modify_sequence($instanceid, function () use ($DB, $ids, $cm) {~;
    $to = q~        $sequence = (function (callable $build) use ($DB, $instanceid) {
            $written = implode(',', $build([]));
            $DB->set_field('flexbook', 'sequence', $written, ['id' => $instanceid]);
            return $written;
        })(function () use ($DB, $ids, $cm) {~;
}
s/\Q$from\E/$to/;
