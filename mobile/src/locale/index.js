import common from './common';
import billing from './billing';
import insurance from './insurance';
import queue from './queue';
import loyalty from './loyalty';
import content from './content';
import v13 from './v13';
import v14 from './v14';
import v15 from './v15';

const parts = [common, billing, insurance, queue, loyalty, content, v13, v14, v15];
export const EXTRA_EN = Object.assign({}, ...parts.map((p) => p.en));
export const EXTRA_AR = Object.assign({}, ...parts.map((p) => p.ar));
