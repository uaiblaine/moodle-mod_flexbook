# AN_settings_row_once_per_process: The course settings row is restored once per process.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    private $settingdone = false;~;
    $to = q~    private static $settingdone = false;~;
}
s/\Q$from\E/$to/;
s/\$this->settingdone/self::\$settingdone/g;
