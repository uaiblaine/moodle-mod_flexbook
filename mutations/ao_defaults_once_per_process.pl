# AO_defaults_once_per_process: Each type of interaction defaults is restored once per process.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    private $defaultsdone = [];~;
    $to = q~    private static $defaultsdone = [];~;
}
s/\Q$from\E/$to/;
s/\$this->defaultsdone/self::\$defaultsdone/g;
