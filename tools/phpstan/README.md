# PHPStan

`composer analyse` runs the locked PHPStan 2.3.7 at level 9 over `superfaktura/` and the module build script, targeting PHP 7.4–8.5.

`prestashop.stub` is a symbol-discovery file for the global PrestaShop classes used by this module. Its signatures were checked against PrestaShop 1.7.8.11, commit `0a0b7c83f3ae4fbbc1aca0ac94332ec3184101f7`. It models the API subset used here, including nullable/unloaded ObjectModel state and dynamic cookie values. It is scanned with `scanFiles`; it must never be required by production or tests. When using a new core API, verify the real core signature before extending these declarations.

Runtime integration still needs a shop. These declarations do not validate routing, authentication, actual permissions, database queries or hooks. The behavioural tests use separate core doubles; those doubles are not substituted into static analysis.

There are no baseline entries, ignored errors or universal object crates. `treatPhpDocTypesAsCertain: false` allows runtime checks at PHP 7.4's untyped union boundaries while retaining the declared PHPDoc call contracts.
