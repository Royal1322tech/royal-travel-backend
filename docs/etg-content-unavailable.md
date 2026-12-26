# Supplier hotels without static content

ETG sandbox returned 745 HIDs for the configured UAE, France and US scope. Three HIDs, 6752812, 7783388 and 8626359, returned HTTP 200 with an empty Content API data list when requested individually in English. The existing hotel/info endpoint also returned no data for each. The 742 available hotel translations and incremental checkpoint remain intact.

With the local reader enabled, ordinary availability results retain their supplier HID and live rates even when static content is missing. Their card fields that require content remain empty. Filters that depend on hotel name, address, stars or amenities exclude only a hotel whose static content cannot be evaluated. The total reflects the matching results shown. Search makes no Content API or hotel/info request in this mode. Room availability is still live. The client can choose to display a generic hotel label for a card without a name. Hotel details for an omitted HID have no locally stored static sections.

The legacy reader behavior remains available while the local reader switch is disabled. ETG must provide static content for the three HIDs to achieve full Content API coverage.
