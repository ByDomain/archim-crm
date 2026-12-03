# archim/crm

Customer relationship management in [ArchIM](https://github.com/ByDomain/ArchIM): what happened in the relationship with
a party, what may be communicated to it, and what is being worked towards. Everything about who the parties are stays in
Party: CRM keeps no customer master data of its own and delegates writes of party data to Party.

## What it answers

- What happened in the relationship with this party (calls, meetings, e-mails, notes), in order, and who took part?
- What may we communicate to this person, through which channel, on which legal basis, since when?
- Which leads became which parties?
- Which opportunities are open, at which stage, with which expected value and next step?
- How accurate was the forecast compared with what happened?

## What it provides

- Interactions about a party, with others taking part, recorded, amended or retracted, and the timeline of a party.
- Consents per person, purpose and channel with their whole history, and whether communication is allowed at a moment.
- Leads, captured, qualified or disqualified, and converted into a party that Party registers, or into one CRM already
  knows.
- Opportunities in a configured pipeline, with the probability of each stage, a revised plan, linked interactions and
  the forecast weighted by probability; a won opportunity makes its party a client in Party.
- Personal data sealed with the key of the party it concerns and erased together with the party.
- Public events without personal data.

## Documentation

- [CRM in the target model][crm]: model, published language, dependencies and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/crm-contract`][crm-contract]: the JSON Schemas of CRM's messages.
- Decisions: [personal data in CRM][adr-0011], [commands to Party][adr-0012].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[crm]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/crm.md
[crm-contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/crm-contract
[adr-0011]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0011-personal-data-in-crm-by-crypto-shredding.md
[adr-0012]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0012-party-accepts-commands-over-the-distributed-bus.md
