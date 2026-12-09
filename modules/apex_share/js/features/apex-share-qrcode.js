/**
 * @file
 * APEX Share - QR code generator.
 *
 * Pure JavaScript QR code encoder that renders the current page URL
 * as a QR code on a <canvas> inside a <dialog> modal. No external
 * dependencies.
 *
 * Uses Drupal.behaviors with once() for proper attach/detach lifecycle.
 *
 * @package Drupal\apex_share
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * QR code module size in pixels.
   *
   * @type {number}
   */
  const MODULE_SIZE = 8;

  /**
   * Quiet zone modules around the QR code.
   *
   * @type {number}
   */
  const QUIET_ZONE = 4;

  /**
   * Handles QR code button click.
   *
   * @param {Event} event
   *   The click event.
   */
  function handleQrClick(event) {
    const button = event.currentTarget;
    const dialog = button
      .closest('.apex-share')
      ?.querySelector('.apex-share__qr-dialog');

    if (!dialog) {
      return;
    }

    const canvas = dialog.querySelector('canvas');
    const hint = dialog.querySelector('.apex-share__qr-hint');
    const raw = button.getAttribute('data-apex-share-qr') || '';
    const url = raw.trim() || window.location.href;

    if (hint && hint.dataset.apexShareHint === undefined) {
      hint.dataset.apexShareHint = hint.textContent;
    }

    if (canvas) {
      // A link too long to encode still opens the dialog, with a hint.
      const rendered = renderQrCode(canvas, url);
      canvas.hidden = !rendered;
      if (hint) {
        hint.textContent = rendered
          ? hint.dataset.apexShareHint
          : Drupal.t('This link is too long to show as a QR code.');
      }
    }

    dialog.showModal();
  }

  /**
   * Handles dialog close button click.
   *
   * @param {Event} event
   *   The click event.
   */
  function handleDialogClose(event) {
    const dialog = event.currentTarget.closest('dialog');

    if (dialog) {
      dialog.close();
    }
  }

  /**
   * Handles click on dialog backdrop to close.
   *
   * @param {Event} event
   *   The click event.
   */
  function handleBackdropClick(event) {
    if (event.target === event.currentTarget) {
      event.currentTarget.close();
    }
  }

  /**
   * Renders a QR code onto a canvas element.
   *
   * Uses a minimal QR encoder for byte mode at error correction level L.
   * Supports URLs up to 106 bytes (versions 1-5).
   *
   * @param {HTMLCanvasElement} canvas
   *   The canvas to render onto.
   * @param {string} text
   *   The text to encode.
   *
   * @return {boolean}
   *   TRUE if the QR code was rendered, FALSE if the text is too long.
   */
  function renderQrCode(canvas, text) {
    const modules = generateQrMatrix(text);

    if (!modules) {
      return false;
    }

    const size = modules.length;
    const totalSize = (size + QUIET_ZONE * 2) * MODULE_SIZE;

    canvas.width = totalSize;
    canvas.height = totalSize;

    const ctx = canvas.getContext('2d');

    if (!ctx) {
      return false;
    }

    // QR code standard requires black modules on white background for
    // maximum scanner compatibility. These are not theme colors.
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, totalSize, totalSize);
    ctx.fillStyle = '#000000';

    for (let row = 0; row < size; row++) {
      for (let col = 0; col < size; col++) {
        if (modules[row][col]) {
          ctx.fillRect(
            (col + QUIET_ZONE) * MODULE_SIZE,
            (row + QUIET_ZONE) * MODULE_SIZE,
            MODULE_SIZE,
            MODULE_SIZE,
          );
        }
      }
    }

    return true;
  }

  /**
   * Generates a QR code matrix for the given text.
   *
   * Minimal implementation supporting byte mode, error correction level L,
   * versions 1-5 (up to 106 characters).
   *
   * @param {string} text
   *   The text to encode.
   *
   * @return {Array<Array<boolean>>|null}
   *   2D boolean matrix, or null if text is too long.
   */
  function generateQrMatrix(text) {
    const data = new TextEncoder().encode(text);

    // Byte-mode capacities at EC level L, versions 1-5 only: the encoder
    // writes one EC block and no version-information area. Version 6
    // needs two blocks and 7+ the version area. Longer text returns null.
    const capacities = [0, 17, 32, 53, 78, 106];

    let version = 0;

    for (let v = 1; v < capacities.length; v++) {
      if (data.length <= capacities[v]) {
        version = v;
        break;
      }
    }

    if (version === 0) {
      return null;
    }

    const size = version * 4 + 17;
    const matrix = Array.from({ length: size }, () => Array(size).fill(false));
    const reserved = Array.from({ length: size }, () =>
      Array(size).fill(false),
    );

    // Place finder patterns.
    placeFinder(matrix, reserved, 0, 0);
    placeFinder(matrix, reserved, size - 7, 0);
    placeFinder(matrix, reserved, 0, size - 7);

    // Place timing patterns.
    for (let i = 8; i < size - 8; i++) {
      matrix[6][i] = i % 2 === 0;
      matrix[i][6] = i % 2 === 0;
      reserved[6][i] = true;
      reserved[i][6] = true;
    }

    // Place alignment pattern for version >= 2.
    if (version >= 2) {
      const pos = getAlignmentPositions(version);

      for (const row of pos) {
        for (const col of pos) {
          if (reserved[row][col]) {
            continue;
          }
          placeAlignment(matrix, reserved, row, col);
        }
      }
    }

    // Reserve format info areas.
    for (let i = 0; i < 9; i++) {
      reserved[8][i] = true;
      reserved[i][8] = true;
    }
    for (let i = 0; i < 8; i++) {
      reserved[8][size - 1 - i] = true;
      reserved[size - 1 - i][8] = true;
    }

    // Dark module.
    matrix[version * 4 + 9][8] = true;
    reserved[version * 4 + 9][8] = true;

    // Encode data.
    const encoded = encodeData(data, version);
    placeData(matrix, reserved, encoded, size);

    // Apply mask 0 (checkerboard).
    applyMask(matrix, reserved, size);

    // Place format info for mask 0, EC level L.
    placeFormatInfo(matrix, size);

    return matrix;
  }

  /**
   * Places a finder pattern at the given position.
   *
   * @param {Array<Array<boolean>>} matrix
   *   The QR matrix.
   * @param {Array<Array<boolean>>} reserved
   *   Reserved module tracking.
   * @param {number} row
   *   Top row.
   * @param {number} col
   *   Left column.
   */
  function placeFinder(matrix, reserved, row, col) {
    for (let r = -1; r <= 7; r++) {
      for (let c = -1; c <= 7; c++) {
        const mr = row + r;
        const mc = col + c;

        if (mr < 0 || mr >= matrix.length || mc < 0 || mc >= matrix.length) {
          continue;
        }

        let val = false;

        if (r >= 0 && r <= 6 && (c === 0 || c === 6)) {
          val = true;
        } else if (c >= 0 && c <= 6 && (r === 0 || r === 6)) {
          val = true;
        } else if (r >= 2 && r <= 4 && c >= 2 && c <= 4) {
          val = true;
        }

        matrix[mr][mc] = val;
        reserved[mr][mc] = true;
      }
    }
  }

  /**
   * Places an alignment pattern centered at (row, col).
   *
   * @param {Array<Array<boolean>>} matrix
   *   The QR matrix.
   * @param {Array<Array<boolean>>} reserved
   *   Reserved module tracking.
   * @param {number} row
   *   Center row.
   * @param {number} col
   *   Center column.
   */
  function placeAlignment(matrix, reserved, row, col) {
    for (let r = -2; r <= 2; r++) {
      for (let c = -2; c <= 2; c++) {
        const val =
          Math.abs(r) === 2 || Math.abs(c) === 2 || (r === 0 && c === 0);
        matrix[row + r][col + c] = val;
        reserved[row + r][col + c] = true;
      }
    }
  }

  /**
   * Gets alignment pattern positions for a version.
   *
   * @param {number} version
   *   QR version (2-10).
   *
   * @return {Array<number>}
   *   Array of alignment pattern center coordinates.
   */
  function getAlignmentPositions(version) {
    const positions = {
      2: [6, 18],
      3: [6, 22],
      4: [6, 26],
      5: [6, 30],
      6: [6, 34],
      7: [6, 22, 38],
      8: [6, 24, 42],
      9: [6, 26, 46],
      10: [6, 28, 52],
    };

    return positions[version] || [6, 18];
  }

  /**
   * Encodes data bytes into a bit stream with error correction.
   *
   * @param {Uint8Array} data
   *   The data bytes.
   * @param {number} version
   *   QR version.
   *
   * @return {Array<number>}
   *   Array of 0/1 bits.
   */
  function encodeData(data, version) {
    // Total codewords per version (EC level L).
    const totalCodewords = [0, 26, 44, 70, 100, 134, 172, 196, 242, 292, 346];
    // EC codewords per version (EC level L).
    const ecCodewords = [0, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18];

    const totalCw = totalCodewords[version];
    const ecCw = ecCodewords[version];
    const dataCw = totalCw - ecCw;

    // Build data stream: mode (0100=byte), char count, data, terminator, padding.
    const bits = [];

    // Mode indicator: byte mode = 0100.
    bits.push(0, 1, 0, 0);

    // Character count (8 bits for versions 1-9, 16 bits for 10+).
    const countBits = version <= 9 ? 8 : 16;

    for (let i = countBits - 1; i >= 0; i--) {
      bits.push((data.length >> i) & 1);
    }

    // Data bits.
    for (const byte of data) {
      for (let i = 7; i >= 0; i--) {
        bits.push((byte >> i) & 1);
      }
    }

    // Terminator (up to 4 zeros).
    const maxBits = dataCw * 8;

    for (let i = 0; i < 4 && bits.length < maxBits; i++) {
      bits.push(0);
    }

    // Pad to byte boundary.
    while (bits.length % 8 !== 0 && bits.length < maxBits) {
      bits.push(0);
    }

    // Pad codewords: alternating 0xEC, 0x11.
    const padBytes = [0xec, 0x11];
    let padIdx = 0;

    while (bits.length < maxBits) {
      const pb = padBytes[padIdx % 2];

      for (let i = 7; i >= 0; i--) {
        bits.push((pb >> i) & 1);
      }

      padIdx++;
    }

    // Convert to codewords for EC calculation.
    const codewords = [];

    for (let i = 0; i < dataCw; i++) {
      let cw = 0;

      for (let b = 0; b < 8; b++) {
        cw = (cw << 1) | (bits[i * 8 + b] || 0);
      }

      codewords.push(cw);
    }

    // Generate EC codewords using Reed-Solomon.
    const ecWords = reedSolomonEncode(codewords, ecCw);

    // Convert EC codewords to bits and append.
    for (const cw of ecWords) {
      for (let i = 7; i >= 0; i--) {
        bits.push((cw >> i) & 1);
      }
    }

    return bits;
  }

  /**
   * Reed-Solomon error correction encoding in GF(256).
   *
   * @param {Array<number>} data
   *   Data codewords.
   * @param {number} ecCount
   *   Number of EC codewords to generate.
   *
   * @return {Array<number>}
   *   Error correction codewords.
   */
  function reedSolomonEncode(data, ecCount) {
    // GF(256) tables.
    const exp = new Array(256);
    const log = new Array(256);
    let val = 1;

    for (let i = 0; i < 256; i++) {
      exp[i] = val;
      log[val] = i;
      val <<= 1;

      if (val >= 256) {
        val ^= 0x11d;
      }
    }

    // Build generator polynomial.
    const gen = new Array(ecCount + 1).fill(0);
    gen[0] = 1;

    for (let i = 0; i < ecCount; i++) {
      for (let j = ecCount; j > 0; j--) {
        if (gen[j - 1] !== 0) {
          gen[j] ^= exp[(log[gen[j - 1]] + i) % 255];
        }
      }

      gen[0] = exp[(log[gen[0]] + i) % 255];
    }

    // Polynomial division.
    const result = new Array(ecCount).fill(0);

    for (const byte of data) {
      const factor = byte ^ result[0];
      result.shift();
      result.push(0);

      if (factor !== 0) {
        for (let i = 0; i < ecCount; i++) {
          if (gen[ecCount - 1 - i] !== 0) {
            result[i] ^= exp[(log[gen[ecCount - 1 - i]] + log[factor]) % 255];
          }
        }
      }
    }

    return result;
  }

  /**
   * Places data bits into the matrix in the zigzag pattern.
   *
   * @param {Array<Array<boolean>>} matrix
   *   The QR matrix.
   * @param {Array<Array<boolean>>} reserved
   *   Reserved module tracking.
   * @param {Array<number>} bits
   *   The encoded bit stream.
   * @param {number} size
   *   Matrix size.
   */
  function placeData(matrix, reserved, bits, size) {
    let bitIdx = 0;
    let upward = true;

    for (let col = size - 1; col >= 0; col -= 2) {
      // Skip timing column.
      if (col === 6) {
        col = 5;
      }

      for (let i = 0; i < size; i++) {
        const row = upward ? size - 1 - i : i;

        for (let c = 0; c < 2; c++) {
          const curCol = col - c;

          if (curCol < 0 || reserved[row][curCol]) {
            continue;
          }

          if (bitIdx < bits.length) {
            matrix[row][curCol] = bits[bitIdx] === 1;
            bitIdx++;
          }
        }
      }

      upward = !upward;
    }
  }

  /**
   * Applies mask pattern 0 (checkerboard) to the matrix.
   *
   * @param {Array<Array<boolean>>} matrix
   *   The QR matrix.
   * @param {Array<Array<boolean>>} reserved
   *   Reserved module tracking.
   * @param {number} size
   *   Matrix size.
   */
  function applyMask(matrix, reserved, size) {
    for (let row = 0; row < size; row++) {
      for (let col = 0; col < size; col++) {
        if (!reserved[row][col] && (row + col) % 2 === 0) {
          matrix[row][col] = !matrix[row][col];
        }
      }
    }
  }

  /**
   * Places format information bits for mask 0, EC level L.
   *
   * @param {Array<Array<boolean>>} matrix
   *   The QR matrix.
   * @param {number} size
   *   Matrix size.
   */
  function placeFormatInfo(matrix, size) {
    // Pre-computed format bits for EC level L, mask 0.
    const formatBits = 0x77c4;

    for (let i = 0; i < 15; i++) {
      const bit = ((formatBits >> (14 - i)) & 1) === 1;

      // Around top-left finder.
      if (i < 6) {
        matrix[i][8] = bit;
      } else if (i < 8) {
        matrix[i + 1][8] = bit;
      } else {
        matrix[8][14 - i] = bit;
      }

      // Around other finders.
      if (i < 8) {
        matrix[8][size - 1 - i] = bit;
      } else {
        matrix[size - 15 + i][8] = bit;
      }
    }
  }

  /**
   * QR code dialog behavior.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexShareQrCode = {
    attach(context) {
      const buttons = once(
        'apex-share-qrcode',
        '[data-apex-share-qr]',
        context,
      );

      buttons.forEach((button) => {
        button.addEventListener('click', handleQrClick);
      });

      const closeButtons = once(
        'apex-share-qr-close',
        '.apex-share__qr-close',
        context,
      );

      closeButtons.forEach((btn) => {
        btn.addEventListener('click', handleDialogClose);
      });

      const dialogs = once(
        'apex-share-qr-dialog',
        '.apex-share__qr-dialog',
        context,
      );

      dialogs.forEach((dialog) => {
        dialog.addEventListener('click', handleBackdropClick);
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const buttons = once.remove(
        'apex-share-qrcode',
        '[data-apex-share-qr]',
        context,
      );

      buttons.forEach((button) => {
        button.removeEventListener('click', handleQrClick);
      });

      const closeButtons = once.remove(
        'apex-share-qr-close',
        '.apex-share__qr-close',
        context,
      );

      closeButtons.forEach((btn) => {
        btn.removeEventListener('click', handleDialogClose);
      });

      const dialogs = once.remove(
        'apex-share-qr-dialog',
        '.apex-share__qr-dialog',
        context,
      );

      dialogs.forEach((dialog) => {
        dialog.removeEventListener('click', handleBackdropClick);
      });
    },
  };
})(Drupal, once);
