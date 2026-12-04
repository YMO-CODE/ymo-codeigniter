<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<style>
  @page { margin: 128px 30px 96px 30px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2328; margin: 0; }
  table { border-collapse: collapse; width: 100%; }
  td, th { vertical-align: top; }
  .r { text-align: right; } .c { text-align: center; } .nw { white-space: nowrap; }
  .mut { color: #6b7280; }
  .b { font-weight: bold; }
  /* Fixed header / footer on every page */
  #hdr { position: fixed; top: -112px; left: 0; right: 0; height: 100px; }
  #hdr .logo { height: 70px; }
  #hdr .co { text-align: right; line-height: 1.45; font-size: 8.5px; color: #374151; }
  #hdr .co .nm { font-size: 11.5px; font-weight: bold; color: #111827; letter-spacing: .03em; }
  #hdr .rule { border-bottom: 2px solid #1e88e5; margin-top: 6px; }
  #ftr { position: fixed; bottom: -84px; left: 0; right: 0; height: 74px; }
  #ftr .ack { border-top: 1px dotted #9ca3af; padding-top: 8px; }
  #ftr .ack td { width: 33.3%; font-size: 8.5px; }
  #ftr .sig { padding-top: 14px; color: #4b5563; }
  /* Parties + title */
  .info td { padding: 0 8px 0 0; line-height: 1.5; }
  .info .lbl { font-size: 7.5px; text-transform: uppercase; letter-spacing: .08em; color: #1e88e5; font-weight: bold; margin-bottom: 1px; }
  .info .big { font-size: 10.5px; font-weight: bold; }
  .ttl { text-align: right; }
  .ttl .t { font-size: 20px; font-weight: bold; color: #1e88e5; letter-spacing: .04em; line-height: 1.1; }
  .ttl table td { padding: 1px 0 1px 8px; font-size: 8.5px; }
  .ttl table td.k { color: #6b7280; text-align: right; }
  .ttl table td.v { font-weight: bold; text-align: right; }
  .note { margin-top: 10px; background: #f3f8fe; border-left: 3px solid #1e88e5; padding: 6px 9px; line-height: 1.5; }
  /* Item tables */
  .items { margin-top: 12px; }
  .items th { background: #1e88e5; color: #fff; font-size: 8.5px; font-weight: bold; padding: 6px 6px; text-align: left; }
  .items th.r { text-align: right; }
  .items td { padding: 5px 6px; border-bottom: 1px solid #e5e9f0; }
  .items tr.z td { background: #f6f9fd; }
  .items .nm { font-weight: bold; font-size: 9px; }
  .items .sub { color: #6b7280; font-size: 7.5px; line-height: 1.35; margin-top: 1px; }
  .items .done { color: #2e7d32; font-weight: bold; }
  .items tr.tot td { border-top: 1.5px solid #1f2328; border-bottom: 0; font-weight: bold; background: #fff; padding-top: 6px; }
  /* Summary */
  .sum { margin-top: 14px; page-break-inside: avoid; }
  .sum .left { width: 52%; padding-right: 16px; line-height: 1.5; }
  .sum .h { font-size: 7.5px; text-transform: uppercase; letter-spacing: .08em; color: #1e88e5; font-weight: bold; margin-top: 8px; }
  .tots td { padding: 4px 8px; }
  .tots tr.g td { background: #1e88e5; color: #fff; font-weight: bold; font-size: 11px; padding: 7px 8px; }
  .tots tr.paid td { color: #2e7d32; }
  .tots tr.due td { color: #c62828; font-weight: bold; font-size: 10px; }
  .qr { width: 96px; height: 96px; }
  .terms { margin-top: 14px; font-size: 7.5px; color: #6b7280; line-height: 1.5; page-break-inside: avoid; }
  .stamp { position: fixed; top: 260px; left: 150px; font-size: 64px; font-weight: bold; color: #c62828; opacity: .13; transform: rotate(-22deg); }
  .stamp.ok { color: #2e7d32; }
</style>
