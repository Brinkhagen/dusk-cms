# Planning and release assurance
| Gate | Evidence | Failure action |
|---|---|---|
| B01 planning | canonical links, requirement mapping, consistent scope and stack | amend before Step 01 |
| B02 evidence | sources, observations vs hypotheses, candidate vs tested hosting | record gaps |
| B03 independent review | actual reviewer examines architecture, threat model, design, dependencies and resource assumptions | resolve findings; no self-issued independent approval |
| I01 foundation | locked build, dual DB/runtime CI, exposure and capacity proof | stop or narrow ADR |
| I02 every increment | exact head, reviewed diff, functional/negative tests, UX, recovery, authorized live smoke | no completion without criteria |
| R01 beta | representative panel install/update/restore, migration pilot, mapped security, support policy | withhold public stability claim |
| R02 stable | independent security review, no unresolved high/critical exploitable findings, verified signed package, measured budgets, owner approval | withhold release |

Risks: private isolation (02), version lifecycle (01/19), DB divergence (01/12), builder accessibility (09), import fidelity (15), crash-safe restore/update (16/17), package trust (18), adoption (19). Step owner must record mitigation and acceptance evidence. Trace PRODUCT IDs to ROADMAP steps to actual test/commit. One current supported stable line initially, security contact, upgrade path, patch policy and EOL notice before beta. No guaranteed SLA. Baseline remains planning until independent review; implementation not authorized here.
