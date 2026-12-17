# Your own NAS against paid cloud storage

Short version: a NAS wins on cost per terabyte, speed at home, privacy and control. Cloud storage
wins on zero maintenance and on surviving a fire or theft. Most people who run a NAS well end up
using both: the NAS as the main home for files, and a small off-site copy of what cannot be
replaced.

## Cost

Cloud storage is a subscription. The price is per month, it rises with the tier you need, and it
never stops. A NAS is bought once and then costs a little electricity.

To compare for yourself:

```
cloud cost over N years = monthly price x 12 x N
NAS cost over N years   = box + disks + (watts x 8.76 x price per kWh x N) + a backup disk
```

A worked example with round numbers (put in your own; prices change and differ by country):

| | Cloud, 2 TB plan | NAS, 4 TB |
|---|---|---|
| Up front | 0 | 250 for a box and a disk |
| Per year | 120 (10 a month) | about 15 of electricity (6 W around the clock at 0.30 per kWh) |
| Backup disk | included | 100, once |
| **After 5 years** | **600** | **about 430** |
| Space | 2 TB, shared by the family | 4 TB, yours, more by swapping the disk |

The gap widens every year after that, and it widens fast once a family needs more than one plan
or a tier above 2 TB. If you already own the hardware, the NAS side starts near zero.

The example is deliberately fair to the cloud: it counts a second disk for backups, which many
comparisons leave out.

## What you gain

- **No monthly bill tied to your photo library.** A phone that films in 4K fills a cloud tier in
  a couple of years; on a NAS it fills a corner of a disk.
- **Speed at home.** Copying a 20 GB folder over the home network takes minutes. Uploading it to
  a cloud service on a home line can take a night.
- **Privacy.** The files are on a disk in your home. Nobody scans them, trains on them, or locks
  the account because an automatic check misread a photo.
- **No lock-in.** Files are plain files in plain folders. Any computer reads them over the
  network, and the disk can be read in another machine.
- **No surprise changes.** A provider can raise prices, shrink a free tier or end a product.
  Your disk does none of that.
- **It works when the internet is down.**
- **One place for everything**: phone photos, computer backups, films, documents, with the same
  folders reachable from every device.

## What you take on

- **Backups are your job.** One disk in one box is a single point of failure. Keep a second copy
  on another disk, and keep the irreplaceable part (photos, documents) somewhere outside the
  house as well: a disk at a relative's home, or a small encrypted cloud bucket. A small
  off-site copy costs far less than storing everything in the cloud.
- **Hardware fails.** Disks wear out. Check the disk health page now and then, and replace a
  disk that reports errors.
- **Fire, theft and lightning** take the NAS and the computer next to it at the same time. Only
  the off-site copy helps.
- **Access from outside is on you.** A cloud service works from anywhere by itself. For a NAS,
  use a private network such as Tailscale (this project adds a page for it) instead of opening
  ports on the router.
- **Updates and attention.** A few minutes a month to install updates and look at the
  dashboard.
- **Sharing with strangers is clumsier** than sending a cloud link.

## Where the cloud is still the right choice

- You have a few gigabytes and no wish to look after a device.
- Several people in different places edit the same documents at the same time.
- You need files to survive a disaster and will not keep an off-site copy yourself.

## Where this project fits

openmediavault makes a small computer with a disk into a NAS. Oracle NAS makes that NAS pleasant
enough to use every day in place of a cloud drive: a file explorer in the browser, a viewer that
opens documents and photos without downloading them, upload from the phone's photo library, and
a dashboard that shows at a glance whether the box is healthy.
