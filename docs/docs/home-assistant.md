# Home Assistant

[PriceBuddy for Home Assistant](https://github.com/jez500/pricebuddy-homeassistant) brings
your PriceBuddy deals into [Home Assistant](https://www.home-assistant.io/). Each tracked
product becomes a device with sensors. Two dashboard cards show your deals. A price drop
fires an event that can start any automation, such as a phone notification.

The integration only reads data. It talks only to your own PriceBuddy server, and it never
changes your products.

| Deals card | Product card |
| --- | --- |
| ![The PriceBuddy deals card in Home Assistant](/screenshots/ha_deal_list.png) | ![The PriceBuddy product card in Home Assistant](/screenshots/ha_product.png) |

## Requirements

* A PriceBuddy server that Home Assistant can reach on the network.
* Home Assistant 2025.9 or later. The integration icon needs Home Assistant 2026.3 or later.

## Install the integration

### HACS (recommended)

[![Open your Home Assistant instance and open the repository in HACS.](https://my.home-assistant.io/badges/hacs_repository.svg)](https://my.home-assistant.io/redirect/hacs_repository/?owner=jez500&repository=pricebuddy-homeassistant&category=integration)

Or add it by hand:

1. In HACS, open the menu (top right) and select **Custom repositories**.
2. Add `https://github.com/jez500/pricebuddy-homeassistant` with the type **Integration**.
3. Search for **PriceBuddy** and select **Download**.
4. Restart Home Assistant.

HACS tells you when there is an update.

### Manual install

1. Download the [repository](https://github.com/jez500/pricebuddy-homeassistant).
2. Copy the `custom_components/pricebuddy` folder, with everything in it, into the
   `custom_components` folder of your Home Assistant `config` folder. The `config` folder
   is the folder that contains `configuration.yaml`.
3. Restart Home Assistant. Reloading the YAML is not enough.

To update a manual install, replace the `pricebuddy` folder, restart Home Assistant and
refresh your browser.

## Set it up

### 1. Create an API key in PriceBuddy

1. In PriceBuddy, open the user menu (top right) and select **API keys**.
2. Create a key. If you give it custom permissions, select:
   * `product:pagination` in the **Product** section. This permission is required.
   * `product:detail` in the **Product** section. This permission is recommended. The
     integration uses it to read the price statistics and the verdict. The product card
     needs it for the verdict and the price range.
   * **Read the authenticated account** in the **Custom endpoints** section. This
     permission is optional. It lets Home Assistant tell two PriceBuddy accounts on the
     same server apart.
3. Copy the key. PriceBuddy shows it only once.

See [API](/api.html) for more about API keys.

### 2. Add the integration in Home Assistant

[![Open your Home Assistant instance and start setting up PriceBuddy.](https://my.home-assistant.io/badges/config_flow_start.svg)](https://my.home-assistant.io/redirect/config_flow_start/?domain=pricebuddy)

1. Go to **Settings > Devices & services > Add integration** and select **PriceBuddy**.
2. Enter your PriceBuddy URL, for example `http://192.168.1.20:8080`, and paste the key.

Your products appear as devices, and the dashboard cards are ready to add.

Home Assistant reads PriceBuddy every 15 minutes. To change the interval, select
**Configure** on the integration. This setting does not change how often PriceBuddy
checks the stores. PriceBuddy keeps its own schedule.

If PriceBuddy rejects the key later, Home Assistant asks you for a new key.

## Dashboard cards

The integration includes two cards. You do not need to add a resource.

1. Edit a dashboard and select **Add card**.
2. Search for **PriceBuddy deals** or **PriceBuddy product** and select it.

Both cards have a visual editor, so you do not need YAML. Both cards use the colours of
your Home Assistant theme, in light and dark mode.

### Deals card

The deals card lists your current deals, with images, stores, prices and tags such as
"Lowest ever" and "Good buy". The smallest card is:

```yaml
type: custom:pricebuddy-deals-card
```

A card with more options:

```yaml
type: custom:pricebuddy-deals-card
title: Deal hunting
layout: grid
max_items: 6
show_target_alert: true
sources:
  - target
  - good
  - lowest
```

* Select a product to open it in PriceBuddy.
* Select the price to open the store page.
* Press and hold a product to open the history of its price sensor.

### Product card

The product card shows one product as the PriceBuddy dashboard does: the price and store,
the verdict, the distance from the average price, and the price range.

```yaml
type: custom:pricebuddy-product-card
entity: sensor.xbox_wireless_controller_price
```

The verdict and the price range need the `product:detail` permission on the API key.
Without it, the card shows only the price and the store.

The [integration README](https://github.com/jez500/pricebuddy-homeassistant#dashboard-cards)
lists every card option.

## What you get

### Sensors

The **PriceBuddy** device has a sensor for each deal list. Each sensor counts the products
and lists them in its `products` attribute:

* `sensor.pricebuddy_tracked_products`
* `sensor.pricebuddy_good_deals`: the products on the **Good to buy** tab.
* `sensor.pricebuddy_at_lowest_price`: the products on the **Lowest** tab.
* `sensor.pricebuddy_target_price_reached`: the products with an in-stock price at or
  below the target price.
* `sensor.pricebuddy_needs_attention`: the products on the **Attention** tab.

Each product gets its own device, with its best price, best store, trend and stock status.
Binary sensors show whether the product is a good deal, at its lowest price, at its target
price, in stock, or needs attention. New products appear after the next poll, and deleted
products go away.

### Events

| Event | When |
| --- | --- |
| `pricebuddy_price_drop` | The price of a product is lower than at the previous poll. |
| `pricebuddy_new_deal` | A product moves onto the **Good to buy** or the **Lowest** tab. |

The integration does not fire events on the first poll after Home Assistant starts.

### Example: notify when a price drops

```yaml
automation:
  - alias: "PriceBuddy price drop"
    triggers:
      - trigger: event
        event_type: pricebuddy_price_drop
    actions:
      - action: notify.notify
        data:
          title: "Price drop: {{ trigger.event.data.title }}"
          message: >-
            {{ trigger.event.data.price }} {{ trigger.event.data.currency }} at
            {{ trigger.event.data.store }} (was {{ trigger.event.data.previous_price }})
          data:
            url: "{{ trigger.event.data.url }}"
            image: "{{ trigger.event.data.image }}"
```

The [integration README](https://github.com/jez500/pricebuddy-homeassistant#what-you-get)
lists every entity, attribute and event field, and has more automation examples.

## Troubleshooting

* **The deal sensors are missing.** The deal sensors use the `filter[segment]` filter of
  the [products API](/api.html). An older PriceBuddy version does not have it. Update
  PriceBuddy.
* **The product card shows no verdict.** Give the API key the `product:detail`
  permission.
* **Home Assistant cannot connect.** Open the PriceBuddy URL from the Home Assistant host.
  Use the address of the server, not `localhost`.

Report a problem with the integration in its
[issue tracker](https://github.com/jez500/pricebuddy-homeassistant/issues).
