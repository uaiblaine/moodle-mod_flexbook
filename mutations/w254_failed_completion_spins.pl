# W254_failed_completion_spins: the completion button spins on after a failed save.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                restore();
                self.notifyNotSaved(error);~;
    $to = q~                self.notifyNotSaved(error);~;
}
s/\Q$from\E/$to/;
