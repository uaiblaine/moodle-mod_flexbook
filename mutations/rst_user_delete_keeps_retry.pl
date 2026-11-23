# RST_user_delete_keeps_retry: Deleting an account leaves its retry entries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\reconciler_state::forget_user((int) $hook->user->id);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
