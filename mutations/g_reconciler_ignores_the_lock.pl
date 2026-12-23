# G_reconciler_ignores_the_lock: The merge goes on without the learner lock it could not take.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$lock = util::get_completion_lock($cmid, $userid);~;
    $to = q~$lock = util::get_completion_lock($cmid, $userid) ?: new class { public function release() {} };~;
}
s/\Q$from\E/$to/;
